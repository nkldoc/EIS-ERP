(function () {
    'use strict';
    var form = document.getElementById('admin-identity-form');
    var input = document.getElementById('admin_operator');
    var container = document.getElementById('admin-identity-history');
    if (!form || !input || !container) return;
    var key = form.getAttribute('data-history-key');
    var history = [];
    function remember(value) {
        value = String(value || '').trim();
        if (!value || value.length > 48) return;
        history = [value].concat(history.filter(function (name) { return name !== value; })).slice(0, 10);
        try { localStorage.setItem(key, JSON.stringify(history)); } catch (ignored) {}
    }
    try {
        var stored = JSON.parse(localStorage.getItem(key) || '[]');
        if (Array.isArray(stored)) history = stored.filter(function (value, index) {
            return typeof value === 'string' && value.trim() !== '' && value.length <= 48 && stored.indexOf(value) === index;
        }).slice(0, 10);
    } catch (ignored) {}
    if (input.value.trim()) remember(input.value);
    history.forEach(function (name) {
        var button = document.createElement('button');
        button.type = 'button';
        button.textContent = name;
        button.addEventListener('click', function () { input.value = name; input.focus(); });
        container.appendChild(button);
    });
    form.addEventListener('submit', function () { remember(input.value); });
}());
