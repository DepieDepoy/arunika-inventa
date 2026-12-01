/*!
 * Vasetra - input nilai uang dengan titik ribuan otomatis.
 *
 * Pakai: <input data-money name="purchase_price" ...>
 *  - Saat mengetik 25000000 tampil 25.000.000 (kursor tetap di posisi yang benar).
 *  - jQuery .val() mengembalikan angka mentah (25000000) dan .val(x) ikut diformat,
 *    sehingga skrip lama yang membaca / mengisi nilai tetap bekerja.
 *  - Data yang dikirim ke server boleh bertitik; server menormalkan kembali
 *    (App\Http\Middleware\NormalizeMoneyInput).
 */
(function () {
    'use strict';

    var SELECTOR = 'input[data-money]';

    function digitsOf(value) {
        var text = String(value == null ? '' : value).trim();
        // Nilai mentah dari database, mis. "15000000.00" → bagian desimal dibuang.
        if (/^-?\d+\.\d{1,2}$/.test(text)) {
            text = String(Math.round(parseFloat(text)));
        }
        // Desimal gaya Indonesia (",50") dibuang; nilai uang Rupiah dibulatkan.
        text = text.split(',')[0];
        return text.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    }

    function format(value) {
        var digits = digitsOf(value);
        return digits === '' ? '' : digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function raw(el) {
        return digitsOf(el && el.value);
    }

    function prepare(el) {
        if (el.dataset.moneyReady) {
            return;
        }
        el.dataset.moneyReady = '1';
        if (el.type === 'number') {
            el.type = 'text';
        }
        el.setAttribute('inputmode', 'numeric');
        el.setAttribute('autocomplete', 'off');
        el.value = format(el.value);
    }

    function onInput(e) {
        var el = e.target;
        if (!el.matches || !el.matches(SELECTOR)) {
            return;
        }
        prepare(el);

        var caret = el.selectionStart || 0;
        var digitsBefore = el.value.slice(0, caret).replace(/\D/g, '').length;
        var formatted = format(el.value);

        if (formatted === el.value) {
            return;
        }
        el.value = formatted;

        // Kembalikan kursor setelah jumlah digit yang sama.
        var pos = 0, seen = 0;
        while (pos < formatted.length && seen < digitsBefore) {
            if (/\d/.test(formatted[pos])) {
                seen++;
            }
            pos++;
        }
        try { el.setSelectionRange(pos, pos); } catch (err) { /* abaikan */ }
    }

    function init(root) {
        (root || document).querySelectorAll(SELECTOR).forEach(prepare);
    }

    document.addEventListener('input', onInput, true);
    document.addEventListener('focusin', function (e) {
        if (e.target.matches && e.target.matches(SELECTOR)) {
            prepare(e.target);
        }
    }, true);

    // Elemen yang ditambahkan belakangan (modal, form dinamis).
    if (window.MutationObserver) {
        new MutationObserver(function (records) {
            records.forEach(function (r) {
                r.addedNodes.forEach(function (n) {
                    if (n.nodeType === 1) {
                        if (n.matches && n.matches(SELECTOR)) { prepare(n); }
                        init(n);
                    }
                });
            });
        }).observe(document.documentElement, { childList: true, subtree: true });
    }

    // jQuery: .val() membaca angka mentah, .val(x) memformat.
    if (window.jQuery) {
        var hooks = window.jQuery.valHooks;
        var original = hooks.text;
        hooks.text = {
            get: function (el) {
                if (el.matches && el.matches(SELECTOR)) {
                    return raw(el);
                }
                return original && original.get ? original.get(el) : undefined;
            },
            set: function (el, value) {
                if (el.matches && el.matches(SELECTOR)) {
                    el.value = format(value);
                    return true;
                }
                return original && original.set ? original.set(el, value) : undefined;
            }
        };
    }

    window.VasetraMoney = { format: format, raw: raw, init: init };

    // Elemen yang sudah ada sekarang (skrip dimuat di akhir halaman) + setelah DOM siap.
    init();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { init(); });
    }
})();
