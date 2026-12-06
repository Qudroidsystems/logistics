/*
 * Background form sending for the staff, provider, merchant, customer and counter pages.
 *
 * Every POST form inside the page body (.main-content) is sent with fetch instead of reloading the page:
 *  - the server answers as before (validate, act, redirect back with a message); the AsyncForms middleware turns
 *    that redirect into {"redirect": url};
 *  - back to the same page: only that page's content is fetched and merged into what is on screen (Idiomorph), so
 *    scroll position, open sections and maps stay put, and the success or error message shows as a toast;
 *  - on to another page (a new thread, a payment page): that page opens normally;
 *  - a file (CSV, PDF): it downloads.
 *
 * Opt out with data-full-reload on a form, a button or any element around them. Forms with a target, forms that a
 * page's own script handles (preventDefault), GET forms and anything outside .main-content are left alone.
 * Pages can listen for the "async:updated" event on document to refresh their own widgets.
 */
(function () {
    'use strict';
    if (!window.fetch || !window.DOMParser || !window.Idiomorph) return;

    var ROOT = '.main-content';
    var KEEP = '[data-async-keep], .leaflet-container, canvas, .apexcharts-canvas, .apexcharts-svg';

    function root(doc) { return (doc || document).querySelector(ROOT); }

    // ---------------------------------------------------------------- toasts

    function toastBox() {
        var box = document.getElementById('async-toasts');
        if (!box) {
            box = document.createElement('div');
            box.id = 'async-toasts';
            box.setAttribute('aria-live', 'polite');
            box.style.cssText = 'position:fixed;top:76px;right:16px;z-index:2000;display:flex;flex-direction:column;gap:8px;max-width:380px;';
            document.body.appendChild(box);
        }
        return box;
    }

    function toast(text, kind, href) {
        if (!text) return;
        var t = document.createElement(href ? 'a' : 'div');
        if (href) {
            t.href = href;
            t.style.textDecoration = 'none';
        }
        var bad = kind === 'error';
        t.setAttribute('role', bad ? 'alert' : 'status');
        var c = bad ? ['#fde8e8', '#8a1c1c', '#f5b5b5'] : (kind === 'info' ? ['#eef5ff', '#1e3a5f', '#bcd3f5'] : ['#e7f6ec', '#14532d', '#a7dcb8']);
        t.style.cssText += ';' + 'background:' + c[0] + ';color:' + c[1] +
            ';border:1px solid ' + c[2] + ';border-radius:10px;padding:10px 14px;font-size:14px;' +
            'box-shadow:0 6px 20px rgba(0,0,0,.12);display:flex;gap:8px;align-items:flex-start;opacity:0;transition:opacity .2s;';
        var icon = document.createElement('i');
        icon.className = bad ? 'ri-error-warning-line' : (kind === 'info' ? 'ri-notification-3-line' : 'ri-checkbox-circle-line');
        var msg = document.createElement('div');
        msg.textContent = text;
        t.appendChild(icon);
        t.appendChild(msg);
        toastBox().appendChild(t);
        requestAnimationFrame(function () { t.style.opacity = '1'; });
        setTimeout(function () {
            t.style.opacity = '0';
            setTimeout(function () { t.remove(); }, 250);
        }, bad || href ? 8000 : 4000);
    }
    window.asyncToast = toast;

    /** The page's own message banners (green = done, amber/red = problem), as the server rendered them. */
    function announce(scope) {
        var shown = 0;
        Array.prototype.forEach.call(scope.querySelectorAll('.cb-banner, .alert-success, .alert-danger, .alert-warning'), function (b) {
            if (shown >= 2 || b.closest('.modal')) return;
            var text = (b.textContent || '').replace(/\s+/g, ' ').trim();
            if (!text || text.length > 300) return;
            var bad = b.classList.contains('warning') || b.classList.contains('alert-danger') || b.classList.contains('alert-warning');
            toast(text, bad ? 'error' : 'success');
            shown++;
        });
    }

    // ---------------------------------------------------------------- progress and buttons

    function progress(on) {
        if (!window.NProgress) return;
        on ? window.NProgress.start() : window.NProgress.done();
    }

    function busy(form, submitter) {
        var buttons = Array.prototype.slice.call(form.querySelectorAll('button:not([type=button]):not([type=reset]), input[type=submit]'));
        var saved = buttons.map(function (b) { return [b, b.disabled]; });
        buttons.forEach(function (b) { b.disabled = true; });
        var label = null;
        if (submitter && submitter.tagName === 'BUTTON') {
            label = submitter.innerHTML;
            var spin = document.createElement('span');
            spin.className = 'spinner-border spinner-border-sm me-1 async-spin';
            spin.setAttribute('aria-hidden', 'true');
            submitter.insertBefore(spin, submitter.firstChild);
        }
        return function done() {
            // After a merge the buttons are the server's again; only undo what is still ours.
            saved.forEach(function (s) { if (s[0].isConnected) s[0].disabled = s[1]; });
            if (submitter && label !== null && submitter.isConnected && submitter.querySelector('.async-spin')) submitter.innerHTML = label;
        };
    }

    // ---------------------------------------------------------------- page update

    function closeModals() {
        Array.prototype.forEach.call(document.querySelectorAll('.modal.show'), function (m) {
            if (window.bootstrap && window.bootstrap.Modal) {
                var inst = window.bootstrap.Modal.getInstance(m);
                if (inst) inst.dispose();
            }
            m.classList.remove('show');
            m.style.display = 'none';
            m.setAttribute('aria-hidden', 'true');
            m.removeAttribute('aria-modal');
        });
        Array.prototype.forEach.call(document.querySelectorAll('.modal-backdrop, .offcanvas-backdrop'), function (b) { b.remove(); });
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');
    }

    function edited(el) {
        if (el.tagName === 'TEXTAREA' || (el.tagName === 'INPUT' && !/^(hidden|checkbox|radio|submit|button|file)$/i.test(el.type))) return el.value !== el.defaultValue;
        if (el.tagName === 'INPUT') return el.checked !== el.defaultChecked;
        if (el.tagName === 'SELECT') return Array.prototype.some.call(el.options, function (o) { return o.selected !== o.defaultSelected; });
        return false;
    }

    /** live: a refresh nobody asked for (new message, dashboard tick): never touch what the person is typing. */
    function morph(next, live) {
        window.Idiomorph.morph(root(), next, {
            morphStyle: 'outerHTML',
            ignoreActiveValue: !!live,
            callbacks: {
                beforeNodeMorphed: function (oldNode, newNode) {
                    if (oldNode.nodeType !== 1) return true;
                    if (live && (oldNode === document.activeElement || edited(oldNode))) return false;
                    // Maps, charts and anything a page script drew: keep what is on screen.
                    if (oldNode.matches(KEEP)) return false;
                    if (oldNode.id && oldNode.children.length && newNode.nodeType === 1 && !newNode.childNodes.length) return false;
                    return true;
                },
                beforeNodeRemoved: function (node) {
                    return !(node.nodeType === 1 && node.matches && node.matches('#async-toasts'));
                }
            }
        });
    }

    function sameDocument(url) {
        return url.origin === location.origin && url.pathname === location.pathname;
    }

    /** Back to this page after an action: fetch it and merge the new content in. Anywhere else: open it. */
    function follow(href, live) {
        var url = new URL(href, location.href);
        if (!sameDocument(url)) {
            location.assign(url.href);
            return Promise.resolve();
        }
        return fetch(url.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } }).then(function (res) {
            var finalUrl = new URL(res.url || url.href);
            if (!res.ok || !sameDocument(finalUrl) || (res.headers.get('content-type') || '').indexOf('text/html') === -1) {
                // A background refresh never navigates away (e.g. signed out in another tab): the next action will.
                if (!live) location.assign(res.url || url.href);
                return;
            }
            return res.text().then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var next = root(doc);
                if (!next) {
                    location.assign(finalUrl.href);
                    return;
                }
                if (!live) closeModals();
                else if (document.querySelector('.modal.show')) return;
                morph(next, live);
                if (finalUrl.href !== location.href) history.replaceState(history.state, '', finalUrl.href);
                if (doc.title) document.title = doc.title;
                if (!live) announce(root());
                document.dispatchEvent(new CustomEvent('async:updated', { detail: { url: finalUrl.href } }));
            });
        });
    }

    function download(res) {
        var cd = res.headers.get('content-disposition') || '';
        var m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd);
        var name = m ? decodeURIComponent(m[1]) : 'download';
        return res.blob().then(function (blob) {
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = name;
            document.body.appendChild(a);
            a.click();
            setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
        });
    }

    function failure(res) {
        var generic = {
            403: "You don't have permission to do that.",
            404: 'That item no longer exists. Refresh the page.',
            413: 'That file is too big.',
            429: 'Too many tries. Wait a moment and try again.'
        };
        var type = res.headers.get('content-type') || '';
        var read = type.indexOf('json') !== -1 ? res.json().then(function (j) { return j && j.message; }, function () { return null; }) : Promise.resolve(null);
        return read.then(function (message) {
            toast(message || generic[res.status] || 'Something went wrong (' + res.status + '). Please try again.', 'error');
        });
    }

    function handle(res) {
        var type = res.headers.get('content-type') || '';
        if (res.status === 419) {
            toast('This page was open too long. It will reload; then try again.', 'error');
            setTimeout(function () { location.reload(); }, 1800);
            return Promise.resolve();
        }
        if (/attachment/i.test(res.headers.get('content-disposition') || '')) return download(res);
        if (!res.ok) return failure(res);
        if (type.indexOf('json') !== -1) {
            return res.json().then(function (j) {
                if (j && j.redirect) return follow(j.redirect);
                if (j && j.message) toast(j.message, 'success');
            });
        }
        if (type.indexOf('text/html') !== -1) {
            // The action answered with a page of its own (no redirect): show it as a normal page would.
            return res.text().then(function (html) {
                document.open();
                document.write(html);
                document.close();
            });
        }
        return download(res);
    }

    // ---------------------------------------------------------------- live pages

    var refreshing = false;

    /** Fetches this page again and merges it in, keeping scroll, open dialogs and whatever is being typed. */
    function refresh() {
        if (refreshing || document.hidden || document.querySelector('form[data-async-busy]')) return Promise.resolve(false);
        refreshing = true;
        return follow(location.href, true).then(function () { return true; }, function () { return false; }).then(function (r) {
            refreshing = false;
            return r;
        });
    }
    window.asyncRefresh = refresh;
    window.asyncNotice = function (text, href) { toast(text, 'info', href); };

    // Conversations and boards: <div data-live-refresh="10"></div> anywhere in the page refreshes it every 10 seconds.
    (function () {
        var el = document.querySelector(ROOT + ' [data-live-refresh]');
        if (!el) return;
        var every = Math.max(5, parseInt(el.getAttribute('data-live-refresh'), 10) || 15) * 1000;
        setInterval(refresh, every);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
    })();

    // ---------------------------------------------------------------- sending

    function eligible(form, submitter) {
        var r = root();
        if (!r || !r.contains(form)) return false;
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return false;
        if (form.closest('[data-full-reload]') || (submitter && submitter.closest('[data-full-reload]'))) return false;
        var target = (submitter && submitter.getAttribute('formtarget')) || form.getAttribute('target');
        if (target && target !== '_self') return false;
        var action = new URL((submitter && submitter.getAttribute('formaction')) || form.getAttribute('action') || location.href, location.href);
        return action.origin === location.origin;
    }

    function formData(form, submitter) {
        try {
            return new FormData(form, submitter || undefined);
        } catch (e) {
            var fd = new FormData(form);
            if (submitter && submitter.name) fd.append(submitter.name, submitter.value || '');
            return fd;
        }
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;
        var submitter = e.submitter || null;
        if (e.defaultPrevented || !(form instanceof HTMLFormElement) || !eligible(form, submitter)) return;
        e.preventDefault();
        if (form.dataset.asyncBusy) return;
        // Respect the browser's own required/pattern checks, as a normal submit would.
        if (!form.noValidate && !(submitter && submitter.formNoValidate) && form.checkValidity && !form.checkValidity()) {
            form.reportValidity();
            return;
        }

        var action = (submitter && submitter.getAttribute('formaction')) || form.getAttribute('action') || location.href;
        var body = formData(form, submitter);
        form.dataset.asyncBusy = '1';
        var done = busy(form, submitter);
        progress(true);

        fetch(action, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'X-Async-Form': '1', 'Accept': 'text/html, application/json' }
        }).then(handle).catch(function () {
            toast('Could not reach the server. Check your connection and try again.', 'error');
        }).then(function () {
            delete form.dataset.asyncBusy;
            done();
            progress(false);
        });
    });
})();
