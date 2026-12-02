document.addEventListener('DOMContentLoaded', function () {
  const appBase = document.body.dataset.appBase || '';
  const districtSelect = document.getElementById('district_id');
  const mandalSelect = document.getElementById('mandal_id');
  const positionSelect = document.getElementById('position_id');
  const areaSelect = document.getElementById('area_id');
  const areaLabel = document.querySelector('label[for="area_id"]');

  const resetArea = () => {
    if (areaSelect) areaSelect.innerHTML = `<option value="">${areaSelect.dataset.placeholder || 'Select position'}</option>`;
  };

  const updateAreaLabel = () => {
    if (!positionSelect || !areaSelect) return;
    const selectedOption = positionSelect.options[positionSelect.selectedIndex];
    const positionLabels = {
      ZPTC: 'ZPTC constituency',
      MPTC: 'MPTC position',
      GRAM_SARPANCH: 'Gram panchayat position',
      WARD_MEMBER: 'Ward member position',
    };
    const label = positionLabels[selectedOption ? selectedOption.dataset.code : ''] || 'Position';
    const placeholder = label === 'Position' ? 'Select position type and mandal first' : `Select ${label.toLowerCase()}`;
    if (areaLabel) areaLabel.textContent = label;
    areaSelect.dataset.placeholder = placeholder;
    if (!areaSelect.value) resetArea();
  };

  const populateMandals = () => {
    if (!districtSelect || !mandalSelect) return;
    const districtId = districtSelect.value;
    mandalSelect.innerHTML = '<option value="">Select mandal</option>';
    resetArea();
    if (!districtId) return;

    fetch(`${appBase}/api/area_options.php?type=mandals&district_id=${encodeURIComponent(districtId)}`)
      .then((response) => {
        if (!response.ok) throw new Error('Unable to load mandals.');
        return response.json();
      })
      .then((data) => {
        data.forEach((item) => {
          const option = document.createElement('option');
          option.value = item.id;
          option.textContent = item.name;
          mandalSelect.appendChild(option);
        });
      })
      .catch(() => {
        mandalSelect.innerHTML = '<option value="">Unable to load mandals</option>';
      });
  };

  const populateAreaOptions = () => {
    if (!districtSelect || !mandalSelect || !positionSelect || !areaSelect) return;
    updateAreaLabel();
    const selectedAreaId = areaSelect.dataset.selectedValue || '';
    areaSelect.dataset.selectedValue = '';
    const districtId = districtSelect.value;
    const mandalId = mandalSelect.value;
    const positionId = positionSelect.value;
    if (!districtId || !mandalId || !positionId) {
      resetArea();
      return;
    }

    fetch(`${appBase}/api/area_options.php?district_id=${districtId}&mandal_id=${mandalId}&position_id=${positionId}`)
      .then((response) => {
        if (!response.ok) throw new Error('Unable to load areas.');
        return response.json();
      })
      .then((data) => {
        resetArea();
        data.forEach((item) => {
          const option = document.createElement('option');
          option.value = item.id;
          option.textContent = item.name;
          option.selected = String(item.id) === selectedAreaId;
          areaSelect.appendChild(option);
        });
        areaSelect.dispatchEvent(new Event('change'));
      })
      .catch(() => {
        areaSelect.innerHTML = '<option value="">Unable to load options</option>';
      });
  };

  [districtSelect, mandalSelect, positionSelect].forEach((element) => {
    if (element) element.addEventListener('change', populateAreaOptions);
  });
  if (districtSelect) districtSelect.addEventListener('change', populateMandals);
  updateAreaLabel();
  populateAreaOptions();
});
