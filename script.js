// GRC Assignment System — UI Script

// ── MODAL ────────────────────────────────────────────────────────────────────
function openModal(id) {
  const el = document.getElementById(id);
  if (el) { el.classList.add('open'); document.body.style.overflow = 'hidden'; }
}
function closeModal(id) {
  const el = document.getElementById(id);
  if (el) { el.classList.remove('open'); document.body.style.overflow = ''; }
}
document.addEventListener('click', e => {
  if (e.target.classList.contains('modal-backdrop')) closeModal(e.target.id);
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-backdrop.open').forEach(m => closeModal(m.id));
  }
});

// ── TABLE SEARCH ─────────────────────────────────────────────────────────────
function tableSearch(inputId, tableId) {
  const input = document.getElementById(inputId);
  const table = document.getElementById(tableId);
  if (!input || !table) return;
  input.addEventListener('input', () => {
    const q = input.value.toLowerCase();
    table.querySelectorAll('tbody tr').forEach(row => {
      row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
  });
}

// ── CONFIRM DELETE ───────────────────────────────────────────────────────────
function confirmDelete(formId, name) {
  if (confirm(`Are you sure you want to remove "${name}"? This action cannot be undone.`)) {
    document.getElementById(formId).submit();
  }
}

// ── AUTO-DISMISS ALERTS ───────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.alert[data-autohide]').forEach(el => {
    setTimeout(() => {
      el.style.transition = 'opacity .4s';
      el.style.opacity = '0';
      setTimeout(() => el.remove(), 400);
    }, 4000);
  });

  // Table search init
  tableSearch('searchInput', 'mainTable');

  // Expertise tags input enhancement
  const expertiseInput = document.getElementById('expertise_areas');
  if (expertiseInput) {
    expertiseInput.placeholder = 'e.g. Mathematics, Statistics, Calculus';
    expertiseInput.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.preventDefault(); }
    });
  }
});

// ── CSV / EXCEL IMPORT ───────────────────────────────────────────────────────
let parsedImportRows = [];

function initImportZone(zoneId, fileInputId, previewTableId) {
  const zone = document.getElementById(zoneId);
  const fileInput = document.getElementById(fileInputId);
  if (!zone || !fileInput) return;

  zone.addEventListener('click', () => fileInput.click());

  zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('drag-over'); });
  zone.addEventListener('dragleave', () => zone.classList.remove('drag-over'));
  zone.addEventListener('drop', e => {
    e.preventDefault(); zone.classList.remove('drag-over');
    const file = e.dataTransfer.files[0];
    if (file) processFile(file, previewTableId);
  });

  fileInput.addEventListener('change', () => {
    if (fileInput.files[0]) processFile(fileInput.files[0], previewTableId);
  });
}

function processFile(file, previewTableId) {
  const name = file.name.toLowerCase();
  if (name.endsWith('.csv') || name.endsWith('.txt')) {
    const reader = new FileReader();
    reader.onload = e => { parsedImportRows = parseCSV(e.target.result); showPreview(parsedImportRows, previewTableId); };
    reader.readAsText(file);
  } else {
    alert('Please upload a CSV file (.csv). For Excel files, save as CSV first.');
  }
}

// ── UPDATED CSV PARSER (Handles Quoted Commas & 8 Columns) ───────────────────

function parseCSV(text) {
  const lines = text.trim().split('\n');
  const rows = [];
  
  // Regex para sa tamang pag-split (iniiwasan ang comma sa loob ng quotes)
  const regex = /,(?=(?:(?:[^"]*"){2})*[^"]*$)/;

  for (let i = 1; i < lines.length; i++) { // Skip header row
    if (lines[i].trim() === '') continue;
    
    // Hatiin ang row at alisin ang excess quotes
    const cols = lines[i].split(regex).map(c => c.trim().replace(/^"|"$/g, ''));
    
    // Dapat ay may 8 columns: ID, Name, Email, Expertise, Days, Start, End, Degree
    if (cols.length >= 7) {
      rows.push({
        employee_id:     cols[0],
        full_name:       cols[1],
        email:           cols[2],
        expertise_areas: cols[3],
        days:            cols[4],
        start:           cols[5],
        end:             cols[6],
        qualification:   cols[7] || ''
      });
    }
  }
  return rows;
}

function showPreview(dataObjects, tableId) {
  const table = document.getElementById(tableId);
  if (!table) return;
  const tbody = table.querySelector('tbody');
  tbody.innerHTML = '';

  // Ipakita ang unang 10 rows bilang preview
  const max = Math.min(dataObjects.length, 10);
  for (let i = 0; i < max; i++) {
    const row = dataObjects[i];
    const tr = document.createElement('tr');
    
    // I-render ang mga cells base sa object keys
    tr.innerHTML = `
      <td>${row.employee_id}</td>
      <td>${row.full_name}</td>
      <td>${row.expertise_areas}</td>
      <td>${row.days} (${row.start}-${row.end})</td>
    `;
    tbody.appendChild(tr);
  }
  
  table.closest('.import-preview')?.classList.remove('hidden');
  const countEl = document.getElementById('importRowCount');
  if (countEl) countEl.textContent = dataObjects.length;
  
  document.getElementById('confirmImportBtn')?.removeAttribute('disabled');
}

function submitImport(targetInputId) {
  if (parsedImportRows.length === 0) { 
    alert('No data to import. Please upload a valid CSV first.'); 
    return; 
  }
  
  const input = document.getElementById(targetInputId);
  if (input) {
    // I-convert ang array of objects sa JSON string para sa PHP
    input.value = JSON.stringify(parsedImportRows);
    input.closest('form').submit();
  }
}

// ── PERIOD FILTER AUTO-SUBMIT ─────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  const periodForm = document.getElementById('periodForm');
  periodForm?.querySelectorAll('select').forEach(sel => {
    sel.addEventListener('change', () => periodForm.submit());
  });
});

// ── EXPORT CSV ───────────────────────────────────────────────────────────────
function exportTableCSV(tableId, filename) {
  const table = document.getElementById(tableId);
  if (!table) return;
  const rows = [];
  table.querySelectorAll('tr').forEach(row => {
    const cells = [];
    row.querySelectorAll('th, td').forEach(cell => {
      cells.push('"' + cell.textContent.trim().replace(/"/g, '""') + '"');
    });
    rows.push(cells.join(','));
  });
  const csv = rows.join('\n');
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = filename || 'export.csv';
  a.click();
}

// ── PROGRESS BARS ─────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.progress-fill[data-pct]').forEach(el => {
    const pct = parseFloat(el.dataset.pct);
    el.style.width = Math.min(pct, 100) + '%';
    if (pct > 100) el.classList.add('over');
    else if (pct < 70) el.classList.add('safe');
  });
});

// ── PRINT ─────────────────────────────────────────────────────────────────────
function printReport() { window.print(); }