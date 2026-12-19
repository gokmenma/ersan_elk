(function () {
    var MORE_ID = 'hm-more-item';

    function isHorizontal() {
        return document.body && document.body.getAttribute('data-layout') === 'horizontal' && window.innerWidth >= 992;
    }

    function topItems(menu) {
        return Array.prototype.filter.call(menu.querySelectorAll('ul.menu-items-list > li'), function (li) {
            return li.id !== MORE_ID && !li.classList.contains('section-entry') && !li.closest('.section-panel') && li.parentElement.closest('li') === null;
        });
    }

    function buildSections(menu) {
        Array.prototype.forEach.call(menu.querySelectorAll('.section-panel'), function (panel) {
            var key = panel.getAttribute('data-section-key');
            var entry = menu.querySelector('.section-entry[data-hm-key="' + key + '"]');
            if (!entry) {
                var entries = menu.querySelectorAll('.section-entry:not([data-hm-key])');
                entry = entries[0] || null;
                if (!entry) return;
                entry.setAttribute('data-hm-key', key);
            }
            if (entry.parentElement.querySelector(':scope > li.hm-section[data-hm-key="' + key + '"]')) return;
            var anchor = entry.querySelector(':scope > a');
            var li = document.createElement('li');
            li.className = 'hm-section';
            li.setAttribute('data-hm-key', key);
            var a = document.createElement('a');
            a.href = 'javascript: void(0);';
            a.className = 'has-arrow waves-effect';
            a.innerHTML = anchor ? anchor.innerHTML : '';
            li.appendChild(a);
            var sub = document.createElement('ul');
            sub.className = 'sub-menu';
            Array.prototype.forEach.call(panel.querySelectorAll('ul.menu-items-list > li'), function (item) {
                var c = item.cloneNode(true);
                Array.prototype.forEach.call(c.querySelectorAll('.star-btn'), function (n) { n.remove(); });
                var ic = c.querySelector(':scope > a > i, :scope > a > svg');
                if (ic) ic.remove();
                sub.appendChild(c);
            });
            li.appendChild(sub);
            entry.parentElement.insertBefore(li, entry.nextSibling);
        });
    }

    function removeSections(menu) {
        Array.prototype.forEach.call(menu.querySelectorAll('li.hm-section'), function (n) { n.remove(); });
        Array.prototype.forEach.call(menu.querySelectorAll('.section-entry[data-hm-key]'), function (n) { n.removeAttribute('data-hm-key'); });
    }

    function tr(v) {
        return (v || '').toLocaleLowerCase('tr');
    }

    function collectLinks(menu) {
        var out = [];
        var seen = {};
        Array.prototype.forEach.call(menu.querySelectorAll('a[href]'), function (a) {
            if (a.closest('#' + MORE_ID) || a.closest('li.hm-section') || a.closest('.hm-search')) return;
            var href = a.getAttribute('href') || '';
            if (href === '' || href.indexOf('javascript') === 0 || href === '#') return;
            var parts = [];
            var li = a.closest('li');
            while (li) {
                var la = li.querySelector(':scope > a .menu-name');
                if (la) parts.unshift(la.textContent.trim());
                li = li.parentElement ? li.parentElement.closest('li') : null;
            }
            var panel = a.closest('.section-panel');
            if (panel) {
                var g = panel.getAttribute('data-group-name') || (panel.querySelector('ul.menu-items-list') || {}).getAttribute && panel.querySelector('ul.menu-items-list').getAttribute('data-group-name');
                if (g) parts.unshift(g);
            }
            var title = parts[parts.length - 1];
            if (!title || seen[href]) return;
            seen[href] = true;
            out.push({ href: a.href, title: title, path: parts.slice(0, -1).join(' › '), key: tr(parts.join(' ')) });
        });
        return out;
    }

    function buildSearch(menu) {
        if (menu.querySelector(':scope > .hm-search')) return;
        var li = document.createElement('div');
        li.className = 'hm-search';
        li.innerHTML = '<i class="bx bx-search"></i><input type="text" class="hm-search-input" placeholder="Menüde ara..." autocomplete="off" spellcheck="false"><div class="hm-search-results" hidden></div>';
        menu.insertBefore(li, menu.firstChild);
        var input = li.querySelector('input');
        var box = li.querySelector('.hm-search-results');
        var links = null;
        var active = -1;

        function render(q) {
            box.innerHTML = '';
            active = -1;
            q = tr(q.trim());
            if (!q) { box.hidden = true; return; }
            if (!links) links = collectLinks(menu);
            var words = q.split(/\s+/);
            var hits = links.filter(function (l) {
                return words.every(function (w) { return l.key.indexOf(w) !== -1; });
            }).slice(0, 30);
            if (!hits.length) {
                var empty = document.createElement('div');
                empty.className = 'hm-search-empty';
                empty.textContent = 'Sonuç bulunamadı';
                box.appendChild(empty);
            }
            hits.forEach(function (h) {
                var a = document.createElement('a');
                a.href = h.href;
                a.className = 'hm-search-item';
                var t = document.createElement('span');
                t.className = 'hm-search-title';
                t.textContent = h.title;
                a.appendChild(t);
                if (h.path) {
                    var pth = document.createElement('span');
                    pth.className = 'hm-search-path';
                    pth.textContent = h.path;
                    a.appendChild(pth);
                }
                box.appendChild(a);
            });
            box.hidden = false;
        }

        function move(d) {
            var items = box.querySelectorAll('.hm-search-item');
            if (!items.length) return;
            if (active >= 0) items[active].classList.remove('is-active');
            active = (active + d + items.length) % items.length;
            items[active].classList.add('is-active');
            items[active].scrollIntoView({ block: 'nearest' });
        }

        input.addEventListener('input', function () { links = null; render(input.value); });
        input.addEventListener('focus', function () { if (input.value) render(input.value); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
            else if (e.key === 'Enter') {
                var items = box.querySelectorAll('.hm-search-item');
                var t = items[active >= 0 ? active : 0];
                if (t) { e.preventDefault(); window.location.href = t.href; }
            } else if (e.key === 'Escape') { input.value = ''; box.hidden = true; input.blur(); }
        });
        document.addEventListener('click', function (e) { if (!li.contains(e.target)) box.hidden = true; });
    }

    function removeSearch(menu) {
        var n = menu.querySelector(':scope > .hm-search');
        if (n) n.remove();
    }

    function reset(menu) {
        var more = document.getElementById(MORE_ID);
        if (more) more.remove();
        topItems(menu).forEach(function (li) { li.classList.remove('hm-hidden'); });
    }

    var firstRun = true;

    function splitKey(count) {
        return 'hm_split_' + window.innerWidth + '_' + count;
    }

    function readSplit(count) {
        try {
            var v = localStorage.getItem(splitKey(count));
            return v === null ? null : parseInt(v, 10);
        } catch (e) { return null; }
    }

    function writeSplit(count, n) {
        try { localStorage.setItem(splitKey(count), String(n)); } catch (e) {}
    }

    function buildInner() {
        var menu = document.getElementById('side-menu');
        if (!menu) return;
        reset(menu);
        removeSections(menu);
        if (!isHorizontal()) { removeSearch(menu); return; }
        buildSearch(menu);
        buildSections(menu);
        if (window.feather) window.feather.replace();

        var items = topItems(menu);
        if (!items.length) return;
        var host = items[items.length - 1].parentElement;
        var limit = menu.getBoundingClientRect().right - 12;
        var moreW = 110;
        var firstOverflow = null;
        var cached = firstRun ? readSplit(items.length) : null;
        firstRun = false;

        if (cached !== null && !isNaN(cached) && cached >= 0 && cached <= items.length) {
            firstOverflow = cached;
        } else {
            var any = items.some(function (li) { return li.getBoundingClientRect().right > limit; });
            firstOverflow = items.length;
            if (any) {
                for (var i = 0; i < items.length; i++) {
                    if (items[i].getBoundingClientRect().right + moreW > limit) { firstOverflow = i; break; }
                }
            }
            writeSplit(items.length, firstOverflow);
        }
        if (firstOverflow >= items.length) return;
        var overflow;
        overflow = items.slice(firstOverflow);

        var more = document.createElement('li');
        more.id = MORE_ID;
        more.className = 'hm-more';
        more.innerHTML = '<a href="javascript: void(0);" class="has-arrow waves-effect"><i data-feather="more-horizontal"></i><span class="menu-name">Daha Fazla</span></a><ul class="sub-menu hm-more-list"></ul>';
        var list = more.querySelector('ul');

        overflow.forEach(function (li) {
            var clone = li.cloneNode(true);
            clone.classList.remove('hm-hidden', 'menu-item-draggable', 'mm-active');
            Array.prototype.forEach.call(clone.querySelectorAll('.star-btn'), function (n) { n.remove(); });
            var a = clone.querySelector(':scope > a');
            if (a) {
                var icon = a.querySelector('i, svg');
                if (icon) icon.remove();
            }
            list.appendChild(clone);
            li.classList.add('hm-hidden');
        });

        host.appendChild(more);
        if (window.feather) window.feather.replace();
    }

    function build() {
        buildInner();
        var menu = document.getElementById('side-menu');
        if (menu) menu.classList.add('hm-built');
    }

    var timer = null;
    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(build, 60);
    }

    build();

    (function bindClose() {
        var menu = document.getElementById('side-menu');
        if (!menu) return;
        menu.addEventListener('click', function (e) {
            var a = e.target.closest('a[href]');
            if (!a || !isHorizontal()) return;
            var href = a.getAttribute('href') || '';
            if (href === '' || href === '#' || href.indexOf('javascript') === 0) return;
            if (!a.closest('ul.sub-menu') && !a.closest('.hm-search-results')) return;
            menu.classList.add('hm-closing');
            if (document.activeElement && document.activeElement.blur) document.activeElement.blur();
        }, true);
        menu.addEventListener('mouseleave', function () { menu.classList.remove('hm-closing'); });
        window.addEventListener('pageshow', function () { menu.classList.remove('hm-closing'); });
    })();

    window.addEventListener('resize', schedule);
    window.addEventListener('load', schedule);
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(function () { build(); });
    }
    new MutationObserver(function (m) {
        for (var i = 0; i < m.length; i++) {
            if (m[i].attributeName === 'data-layout') { build(); break; }
        }
    }).observe(document.body || document.documentElement, { attributes: true, attributeFilter: ['data-layout'] });
})();
