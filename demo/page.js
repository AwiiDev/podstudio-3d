/* Fiche produit de la démo : nom, prix, couleur, taille, et la variation transmise au studio. */
(function () {
    'use strict';

    var boot = window.PODSTUDIO_DEMO_BOOT;
    var key = window.PODSTUDIO_DEMO_KEY;
    var p = boot.product;
    var $ = function (id) { return document.getElementById(id); };
    var cur = boot.currency;
    var money = function (n) {
        var parts = Number(n).toFixed(cur.decimals).split('.');
        var s = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, cur.thousand ? '\u00a0' : '') + (parts[1] ? cur.decimal + parts[1] : '');
        return cur.position.indexOf('right') === 0 ? s + (cur.position === 'right_space' ? '\u00a0' : '') + cur.symbol : cur.symbol + s;
    };
    var MUG = '<svg class="shot__mug" viewBox="0 0 320 300" role="img" aria-label="Mug blanc">' +
        '<ellipse cx="150" cy="276" rx="118" ry="14" fill="#141414" opacity=".08"/>' +
        '<path d="M250 96h22a42 42 0 0 1 0 84h-22" fill="none" stroke="#E6E0D3" stroke-width="20"/>' +
        '<rect x="40" y="40" width="220" height="232" rx="26" fill="#FFFFFF" stroke="#E6E0D3" stroke-width="3"/>' +
        '<ellipse cx="150" cy="44" rx="110" ry="16" fill="#F3EEE4" stroke="#E6E0D3" stroke-width="3"/>' +
        '<rect x="70" y="104" width="160" height="96" rx="10" fill="none" stroke="#5E17EB" stroke-width="2" stroke-dasharray="7 7"/>' +
        '<text x="150" y="158" text-anchor="middle" font-family="Bricolage Grotesque, sans-serif" font-size="17" font-weight="600" fill="#5E17EB">Votre design ici</text></svg>';

    document.title = p.name + ' : démo PODStudio 3D';
    $('name').textContent = p.name;
    document.querySelectorAll('.switch a').forEach(function (a) {
        if (a.dataset.key === key) a.setAttribute('aria-current', 'page');
    });

    var front = boot.config.zones.filter(function (z) { return z.photo; })[0];
    $('shot').innerHTML = (front ? '<img src="' + front.photo.url + '" alt="' + p.name + ', vue de face" width="' + front.photo.width + '" height="' + front.photo.height + '" />' : MUG) +
        '<span class="shot__label">' + boot.config.zones.length + (boot.config.zones.length > 1 ? ' zones d\'impression' : ' zone d\'impression') + '</span>';

    // Couleur et taille (produit variable) : la variation choisie est lue par le studio à l'ouverture.
    var chosen = {};
    var opts = $('opts');
    (p.attributes || []).forEach(function (attr) {
        var isColor = attr.key.replace('attribute_', '') === boot.config.colorAttribute || /colou?r|couleur/i.test(attr.key);
        var box = document.createElement('div');
        box.className = 'opt';
        box.innerHTML = '<label>' + attr.label + '</label><div class="' + (isColor ? 'swatches' : 'sizes') + '" role="group" aria-label="' + attr.label + '"></div>';
        var row = box.lastChild;
        attr.options.forEach(function (o, i) {
            var b = document.createElement('button');
            b.type = 'button';
            b.setAttribute('aria-pressed', i === 0 ? 'true' : 'false');
            if (isColor) {
                b.style.setProperty('--c', boot.config.colors[o.value] || '#ddd');
                b.title = o.label;
                b.setAttribute('aria-label', o.label);
            } else {
                b.textContent = o.label;
            }
            b.addEventListener('click', function () {
                row.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
                chosen[attr.key] = o.value;
                update();
            });
            row.appendChild(b);
        });
        chosen[attr.key] = attr.options[0] && attr.options[0].value;
        opts.appendChild(box);
    });

    function update() {
        var v = (p.variations || []).filter(function (x) {
            return Object.keys(chosen).every(function (k) { return !x.attributes[k] || x.attributes[k] === chosen[k]; });
        })[0];
        $('variation').value = v ? String(v.id) : '0';
        $('price').innerHTML = money(v ? v.price : p.price) + ' <small>+ impression selon la technique</small>';
    }
    update();

    var wa = 'Bonjour AwiiDev 👋 J\'ai testé la démo PODStudio 3D et je voudrais ce studio pour ma boutique.';
    document.querySelectorAll('[data-wa]').forEach(function (a) { a.href = 'https://wa.me/213660905135?text=' + encodeURIComponent(wa); });
})();
