/*
 * PODStudio 3D, démo statique.
 *
 * Le studio est exactement celui de l'extension WordPress. Seul le serveur est remplacé : ce fichier
 * intercepte les appels REST (podstudio/v1) et y répond dans le navigateur. Rien n'est envoyé ailleurs,
 * les images importées restent sur l'appareil du visiteur et le « panier » mène à une page de récapitulatif.
 */
(function () {
    'use strict';

    var DATA = window.PODSTUDIO_DEMO;
    var params = new URLSearchParams(location.search);
    var keys = Object.keys(DATA);
    var key = keys.indexOf(params.get('p')) >= 0 ? params.get('p') : keys[0];
    var boot = DATA[key];
    var API = 'https://podstudio.demo/v1';
    var ORDER_KEY = 'podstudio-demo-order';

    boot.restUrl = API;
    boot.ajaxUrl = 'https://podstudio.demo/ajax';
    boot.cartUrl = 'commande.html?p=' + key;
    window.PODSTUDIO_DEMO_KEY = key;
    window.PODSTUDIO_DEMO_BOOT = boot;

    // Données de démarrage lues par le loader du studio (même format que la page produit WordPress).
    var json = document.createElement('script');
    json.type = 'application/json';
    json.id = 'podstudio-boot';
    json.textContent = JSON.stringify(boot);
    document.body.appendChild(json);
    var root = document.createElement('div');
    root.id = 'podstudio-root';
    document.body.appendChild(root);

    /* ------------------------------------------------------------------ */
    /* Faux serveur REST                                                   */
    /* ------------------------------------------------------------------ */
    var designs = {};
    var renders = {};
    var uuid = function () {
        return crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
            var r = (Math.random() * 16) | 0;
            return (c === 'x' ? r : (r & 3) | 8).toString(16);
        });
    };
    var ok = { valid: true, errors: [], warnings: [] };
    var wait = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };
    var reply = function (status, body) {
        return new Response(JSON.stringify(body), { status: status, headers: { 'Content-Type': 'application/json' } });
    };
    var fail = function (status, code, message) { return reply(status, { code: code, message: message, data: { status: status } }); };
    var size = function (blob) {
        return createImageBitmap(blob).then(function (bmp) {
            var s = { width: bmp.width, height: bmp.height };
            bmp.close && bmp.close();
            return s;
        });
    };
    var dataUrl = function (blob) {
        return new Promise(function (resolve) {
            var fr = new FileReader();
            fr.onload = function () { resolve(fr.result); };
            fr.onerror = function () { resolve(''); };
            fr.readAsDataURL(blob);
        });
    };
    var publicDesign = function (d) {
        return { id: d.id, status: d.status, productId: d.productId, variationId: d.variationId, revision: d.revision, document: d.document, validation: null, updatedAt: d.updatedAt, assets: d.assets };
    };

    async function handle(method, path, init) {
        await wait(90 + Math.random() * 120);
        var body = init && init.body;
        var m;

        if (method === 'POST' && path === '/designs') {
            var input = JSON.parse(body || '{}');
            var d = { id: uuid(), status: 'draft', productId: input.product_id, variationId: input.variation_id || 0, revision: 1, document: { schemaVersion: 1, zones: {} }, updatedAt: new Date().toISOString(), assets: [] };
            designs[d.id] = d;
            return reply(201, publicDesign(d));
        }
        if ((m = path.match(/^\/designs\/([0-9a-f-]{36})$/))) {
            var design = designs[m[1]];
            if (!design) return fail(404, 'podstudio_not_found', 'Design introuvable.');
            if (method === 'GET') return reply(200, publicDesign(design));
            if (method === 'PUT') {
                var save = JSON.parse(body || '{}');
                if (save.revision !== design.revision) return fail(409, 'podstudio_conflict', 'Ce design a été modifié ailleurs.');
                design.document = save.document;
                design.variationId = save.variation_id || 0;
                design.revision += 1;
                design.updatedAt = new Date().toISOString();
                return reply(200, { revision: design.revision, validation: ok, pricing: { base_fee: 0, zones: {}, total: 0 } });
            }
        }
        if (method === 'POST' && path === '/uploads') {
            var file = body.get('file');
            if (!file || !/^image\/(png|jpeg|webp)$/.test(file.type)) return fail(415, 'podstudio_bad_type', 'Formats acceptés : PNG, JPEG ou WebP.');
            if (file.size > boot.settings.maxUploadMb * 1048576) return fail(413, 'podstudio_too_large', 'Image trop lourde pour la démo.');
            var dim = await size(file).catch(function () { return null; });
            if (!dim) return fail(415, 'podstudio_bad_image', 'Cette image ne peut pas être lue.');
            var asset = { id: uuid(), kind: 'upload', width: dim.width, height: dim.height, mime: file.type, url: URL.createObjectURL(file) };
            return reply(201, asset);
        }
        if (method === 'POST' && (m = path.match(/^\/designs\/([0-9a-f-]{36})\/renders$/))) {
            var png = body.get('file');
            var info = await size(png).catch(function () { return { width: 0, height: 0 }; });
            var list = (renders[m[1]] = renders[m[1]] || []);
            var item = { kind: body.get('kind'), zone: body.get('zone'), width: info.width, height: info.height, bytes: png.size };
            if (item.kind === 'preview') item.dataUrl = await dataUrl(png);
            list.push(item);
            return reply(201, { id: uuid() });
        }
        if (method === 'POST' && (m = path.match(/^\/designs\/([0-9a-f-]{36})\/cart$/))) {
            var cart = JSON.parse(body || '{}');
            var dz = designs[m[1]];
            if (!dz) return fail(404, 'podstudio_not_found', 'Design introuvable.');
            var files = renders[m[1]] || [];
            var preview = files.filter(function (f) { return f.kind === 'preview'; }).pop();
            var zones = boot.config.zones;
            var order = {
                product: boot.product.name,
                key: key,
                quantity: cart.quantity || 1,
                // Libellés lisibles (« Couleur : Violet ») plutôt que les identifiants WooCommerce.
                attributes: (boot.product.attributes || []).reduce(function (acc, a) {
                    var v = (cart.attributes || {})[a.key];
                    if (v) {
                        var o = (a.options || []).filter(function (x) { return x.value === v; })[0];
                        acc[a.label] = o ? o.label : v;
                    }
                    return acc;
                }, {}),
                variationId: cart.variation_id || 0,
                preview: preview ? preview.dataUrl : '',
                prints: files.filter(function (f) { return f.kind === 'print'; }).map(function (f) {
                    var z = zones.filter(function (x) { return x.id === f.zone; })[0];
                    return { zone: z ? z.name : f.zone, width: f.width, height: f.height, dpi: z ? z.print_dpi : 300, bytes: f.bytes };
                }),
                objects: Object.keys(dz.document.zones || {}).reduce(function (n, z) { return n + ((dz.document.zones[z].objects || []).length); }, 0),
                at: Date.now(),
            };
            try {
                sessionStorage.setItem(ORDER_KEY, JSON.stringify(order));
            } catch (e) {
                order.preview = '';
                try { sessionStorage.setItem(ORDER_KEY, JSON.stringify(order)); } catch (e2) { /* stockage plein : la page récapitulative le signale */ }
            }
            dz.status = 'snapshot';
            return reply(200, { designId: dz.id, cartUrl: boot.cartUrl, validation: ok });
        }
        if (method === 'GET' && path === '/templates') return reply(200, []);
        if (method === 'GET' && path === '/ai') return reply(200, { ops: [], quota: 0 });
        return fail(404, 'rest_no_route', 'Route absente de la démo.');
    }

    var realFetch = window.fetch.bind(window);
    window.fetch = function (input, init) {
        var url = typeof input === 'string' ? input : input instanceof URL ? input.href : input.url;
        if (url.indexOf(API) !== 0) return realFetch(input, init);
        var method = ((init && init.method) || 'GET').toUpperCase();
        var path = url.slice(API.length).split('?')[0];
        return handle(method, path, init).catch(function () { return fail(500, 'podstudio_demo_error', 'Erreur de la démo.'); });
    };
})();
