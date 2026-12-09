document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('.verification-form');
    const fields = ['ongkir', 'diskon'].map(function (id) {
        return document.getElementById(id);
    });
    const prices = Array.from(document.querySelectorAll('.verification-price'));
    const total = document.getElementById('totalTagihan');

    if (!form || fields.some(function (field) { return !field; }) || !total) return;

    const formatRupiah = new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0
    });

    function updateTotal() {
        const principal = prices.reduce(function (sum, field) {
            return sum + (Number(field.value) || 0) * Number(field.dataset.jumlah);
        }, 0);
        const shipping = Number(fields[0].value) || 0;
        const discount = Number(fields[1].value) || 0;
        total.textContent = formatRupiah.format(Math.max(0, principal + shipping - discount));
    }

    fields.concat(prices).forEach(function (field) {
        field.addEventListener('input', updateTotal);
    });
});
