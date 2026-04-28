// Common JavaScript functions for Kasir Multi-Tenant

// Format number to currency
function formatCurrency(number) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0
    }).format(number);
}

// Show confirmation dialog
function confirmAction(message) {
    return confirm(message);
}

// Auto calculate harga jual based on harga beli and markup
function calculateHargaJual(hargaBeliInput, markupInput, hargaJualInput) {
    const hargaBeli = parseFloat(hargaBeliInput.value) || 0;
    const markup = parseFloat(markupInput.value) || 0;
    const hargaJual = hargaBeli * (1 + (markup / 100));
    hargaJualInput.value = hargaJual.toFixed(2);
}

// Initialize auto calculation for barang forms
document.addEventListener('DOMContentLoaded', function() {
    // Auto calculate harga jual in barang form
    const hargaBeliInput = document.querySelector('input[name="harga_beli"]');
    const markupInput = document.querySelector('input[name="persentase_markup"]');
    const hargaJualInput = document.querySelector('input[name="harga_jual"]');
    
    if (hargaBeliInput && markupInput && hargaJualInput) {
        hargaBeliInput.addEventListener('input', function() {
            calculateHargaJual(hargaBeliInput, markupInput, hargaJualInput);
        });
        
        markupInput.addEventListener('input', function() {
            calculateHargaJual(hargaBeliInput, markupInput, hargaJualInput);
        });
    }
    
    // Auto uppercase for kode fields
    const kodeFields = document.querySelectorAll('input[name*="kode"]');
    kodeFields.forEach(function(field) {
        field.addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });
    });
    
    // Auto format phone numbers
    const phoneFields = document.querySelectorAll('input[type="tel"], input[name*="telepon"]');
    phoneFields.forEach(function(field) {
        field.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9+-\s]/g, '');
        });
    });
    
    // Search functionality for tables
    const searchInputs = document.querySelectorAll('input[type="search"]');
    searchInputs.forEach(function(searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const table = this.closest('.card').querySelector('table');
            if (table) {
                const rows = table.querySelectorAll('tbody tr');
                rows.forEach(function(row) {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(searchTerm) ? '' : 'none';
                });
            }
        });
    });
});

// Print functionality
function printElement(elementId) {
    const printContent = document.getElementById(elementId).innerHTML;
    const originalContent = document.body.innerHTML;
    
    document.body.innerHTML = printContent;
    window.print();
    document.body.innerHTML = originalContent;
    location.reload();
}

// Export to Excel (basic implementation)
function exportToExcel(tableId, filename) {
    const table = document.getElementById(tableId);
    let csv = [];
    
    // Get headers
    const headers = [];
    table.querySelectorAll('thead th').forEach(function(th) {
        headers.push(th.textContent.trim());
    });
    csv.push(headers.join(','));
    
    // Get rows
    table.querySelectorAll('tbody tr').forEach(function(row) {
        const rowData = [];
        row.querySelectorAll('td').forEach(function(td) {
            rowData.push(td.textContent.trim().replace(/,/g, ''));
        });
        csv.push(rowData.join(','));
    });
    
    // Download CSV
    const csvContent = "data:text/csv;charset=utf-8," + csv.join('\n');
    const encodedUri = encodeURI(csvContent);
    const link = document.createElement("a");
    link.setAttribute("href", encodedUri);
    link.setAttribute("download", filename + ".csv");
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Date range helpers
function setDateRange(range) {
    const today = new Date();
    let startDate, endDate;
    
    switch(range) {
        case 'today':
            startDate = today;
            endDate = today;
            break;
        case 'yesterday':
            const yesterday = new Date(today);
            yesterday.setDate(yesterday.getDate() - 1);
            startDate = yesterday;
            endDate = yesterday;
            break;
        case 'this_week':
            const firstDay = new Date(today);
            firstDay.setDate(today.getDate() - today.getDay());
            startDate = firstDay;
            endDate = today;
            break;
        case 'this_month':
            startDate = new Date(today.getFullYear(), today.getMonth(), 1);
            endDate = today;
            break;
        case 'last_month':
            startDate = new Date(today.getFullYear(), today.getMonth() - 1, 1);
            endDate = new Date(today.getFullYear(), today.getMonth(), 0);
            break;
        default:
            return;
    }
    
    // Format dates as YYYY-MM-DD
    const formatDate = (date) => date.toISOString().split('T')[0];
    
    document.querySelector('input[name="start_date"]').value = formatDate(startDate);
    document.querySelector('input[name="end_date"]').value = formatDate(endDate);
}

// Notification system
function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `notification notification-${type}`;
    notification.innerHTML = `
        <div class="notification-content">
            <span class="notification-message">${message}</span>
            <button class="notification-close" onclick="this.parentElement.parentElement.remove()">&times;</button>
        </div>
    `;
    
    // Add styles if not exists
    if (!document.querySelector('#notification-styles')) {
        const styles = document.createElement('style');
        styles.id = 'notification-styles';
        styles.textContent = `
            .notification {
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 1000;
                min-width: 300px;
                max-width: 500px;
                background: white;
                border-radius: 5px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                border-left: 4px solid #007bff;
            }
            .notification-success { border-left-color: #28a745; }
            .notification-error { border-left-color: #dc3545; }
            .notification-warning { border-left-color: #ffc107; }
            .notification-content {
                padding: 15px;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
            .notification-close {
                background: none;
                border: none;
                font-size: 18px;
                cursor: pointer;
                color: #6c757d;
            }
        `;
        document.head.appendChild(styles);
    }
    
    document.body.appendChild(notification);
    
    // Auto remove after 5 seconds
    setTimeout(() => {
        if (notification.parentElement) {
            notification.remove();
        }
    }, 5000);
}

// Form validation
function validateForm(form) {
    const requiredFields = form.querySelectorAll('[required]');
    let isValid = true;
    
    requiredFields.forEach(field => {
        if (!field.value.trim()) {
            field.style.borderColor = '#dc3545';
            isValid = false;
        } else {
            field.style.borderColor = '';
        }
    });
    
    return isValid;
}