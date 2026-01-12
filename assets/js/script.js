document.addEventListener('DOMContentLoaded', function() {
    // Print Functionality
    const printBtn = document.getElementById('printRosterBtn');
    if (printBtn) {
        printBtn.addEventListener('click', function() {
            window.print();
        });
    }
});
