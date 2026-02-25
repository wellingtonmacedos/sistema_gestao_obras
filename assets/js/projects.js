
document.addEventListener('DOMContentLoaded', function() {
    // Currency Mask
    const moneyInputs = document.querySelectorAll('.money');
    if (moneyInputs.length > 0) {
        moneyInputs.forEach(input => {
            input.addEventListener('input', function(e) {
                let value = e.target.value.replace(/\D/g, '');
                value = (value / 100).toFixed(2) + '';
                value = value.replace('.', ',');
                value = value.replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
                e.target.value = value;
            });
        });
    }

    // Delete Confirmation
    const confirmDeleteBtn = document.getElementById('confirmDeleteBtn');
    if (confirmDeleteBtn) {
        confirmDeleteBtn.addEventListener('click', function() {
            if (deleteId) {
                const form = document.getElementById('delete-form-' + deleteId);
                if (form) form.submit();
            }
        });
    }
});

let deleteId = null;
function confirmDelete(id) {
    deleteId = id;
    var myModal = new bootstrap.Modal(document.getElementById('deleteModal'));
    myModal.show();
}
