document.addEventListener('DOMContentLoaded', function () {
  const districtSelect = document.getElementById('district_id');
  const mandalSelect = document.getElementById('mandal_id');
  const positionSelect = document.getElementById('position_id');
  const areaSelect = document.getElementById('area_id');

  const populateAreaOptions = () => {
    if (!districtSelect || !mandalSelect || !positionSelect || !areaSelect) return;
    const districtId = districtSelect.value;
    const mandalId = mandalSelect.value;
    const positionId = positionSelect.value;
    if (!districtId || !mandalId || !positionId) {
      areaSelect.innerHTML = '<option value="">Select relevant area</option>';
      return;
    }

    fetch(`/api/area_options.php?district_id=${districtId}&mandal_id=${mandalId}&position_id=${positionId}`)
      .then((response) => response.json())
      .then((data) => {
        areaSelect.innerHTML = '<option value="">Select relevant area</option>';
        data.forEach((item) => {
          const option = document.createElement('option');
          option.value = item.id;
          option.textContent = item.name;
          areaSelect.appendChild(option);
        });
      })
      .catch(() => {
        areaSelect.innerHTML = '<option value="">Unable to load options</option>';
      });
  };

  [districtSelect, mandalSelect, positionSelect].forEach((element) => {
    if (element) element.addEventListener('change', populateAreaOptions);
  });
});
