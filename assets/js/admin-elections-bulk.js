(function () {
    const form = document.getElementById('bulkElectionForm');
    const fileInput = document.getElementById('bulk_election_file');
    const uploadButton = document.getElementById('bulkElectionValidate');
    const resultPanel = document.getElementById('bulkElectionResults');
    const resultSummary = document.getElementById('bulkElectionSummary');
    const resultRows = document.getElementById('bulkElectionResultRows');
    const releaseButton = document.getElementById('bulkElectionRelease');
    const reportButton = document.getElementById('bulkElectionReport');
    if (!form || !fileInput) return;
    let batchId = '';
    const csrfInput = form.querySelector('input[name="csrf"]');
    if (!csrfInput) return;
    const csrf = csrfInput.value;
    const endpoint = (document.body.dataset.appBase || '') + '/admin/elections_bulk.php';

    function renderRows(rows) {
        resultRows.replaceChildren();
        rows.forEach(function (row) {
            const tr = document.createElement('tr');
            [row.excel_row, row.election_name || '(unnamed)', row.released ? 'Released' : (row.errors && row.errors.length ? row.errors.join('; ') : 'Ready')].forEach(function (value) {
                const td = document.createElement('td');
                td.textContent = String(value);
                tr.appendChild(td);
            });
            resultRows.appendChild(tr);
        });
    }

    async function post(action, extra, fileForm) {
        const body = fileForm ? new FormData(form) : new FormData();
        body.set('action', action);
        body.set('csrf', csrf);
        Object.entries(extra || {}).forEach(function (entry) { body.set(entry[0], entry[1]); });
        const response = await fetch(endpoint, { method: 'POST', body: body, credentials: 'same-origin' });
        const data = await response.json();
        if (!response.ok || data.error) throw new Error(data.error || 'The request failed.');
        return data;
    }

    fileInput.addEventListener('change', function () {
        uploadButton.disabled = !fileInput.files.length;
        batchId = '';
        resultPanel.hidden = true;
    });

    uploadButton.addEventListener('click', async function () {
        if (!fileInput.files.length) return;
        uploadButton.disabled = true;
        uploadButton.textContent = 'Checking…';
        try {
            const data = await post('validate', {}, true);
            batchId = data.batch_id;
            renderRows(data.rows);
            resultSummary.textContent = data.valid_count + ' ready to release · ' + data.invalid_count + ' need correction';
            releaseButton.hidden = data.valid_count === 0;
            reportButton.hidden = data.invalid_count === 0;
            resultPanel.hidden = false;
        } catch (error) {
            window.alert(error.message);
        } finally {
            uploadButton.disabled = false;
            uploadButton.textContent = 'Validate file';
        }
    });

    releaseButton.addEventListener('click', async function () {
        if (!batchId || !window.confirm('Release the elections that passed validation?')) return;
        releaseButton.disabled = true;
        releaseButton.textContent = 'Rechecking and releasing…';
        try {
            const data = await post('release', { batch_id: batchId });
            renderRows(data.rows);
            resultSummary.textContent = data.released_count + ' released · ' + data.failed_count + ' not released';
            releaseButton.hidden = true;
            reportButton.hidden = data.failed_count === 0;
        } catch (error) {
            window.alert(error.message);
            releaseButton.disabled = false;
        } finally {
            releaseButton.textContent = 'Release valid elections';
        }
    });

    reportButton.addEventListener('click', async function () {
        if (!batchId) return;
        try {
            const body = new FormData();
            body.set('action', 'report');
            body.set('csrf', csrf);
            body.set('batch_id', batchId);
            const response = await fetch(endpoint, { method: 'POST', body: body, credentials: 'same-origin' });
            if (!response.ok) throw new Error(await response.text());
            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = 'failed_elections.xlsx';
            link.click();
            URL.revokeObjectURL(url);
        } catch (error) {
            window.alert(error.message);
        }
    });
})();

