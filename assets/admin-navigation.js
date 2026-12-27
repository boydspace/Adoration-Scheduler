(() => {
    'use strict';
    const view = '#adoration-admin-view';
    const sidebar = '#toplevel_page_adoration_scheduler_dashboard';
    const links = sidebar + ' a, ' + view + ' .nav-tab-wrapper a';
    const current = () => document.querySelector(view);
    if (!current()) return;
    let pending, dirty = false;
    const markDirty = event => {
        if (event.target.closest('[data-adoration-design]')) return;
        if (event.target.closest(view + ' form[method="post" i]')) dirty = true;
    };
    document.addEventListener('input', markDirty);
    document.addEventListener('change', markDirty);
    const editors = root => [...root.querySelectorAll('textarea.wp-editor-area')];
    function canLeave() {
        return !(dirty || current().querySelector("[data-adoration-design]")?.adorationDirty?.() || editors(current()).some(field => window.tinymce?.get(field.id)?.isDirty()))
            || confirm('Leave without saving your changes?');
    }
    function init(root) {
        for (const field of editors(root)) {
            const wrapper = field.closest('.wp-editor-wrap');
            if (!wrapper || !window.wp?.editor?.initialize) throw new Error('Missing editor');
            wrapper.replaceWith(field);
            wp.editor.initialize(field.id, {
                tinymce: !!window.tinymce, quicktags: true, mediaButtons: false
            });
        }
        // Only re-run initialization blocks marked by our own admin templates.
        for (const tag of root.querySelectorAll('script[data-adoration-init]:not([src])')) {
            const script = document.createElement('script');
            script.textContent = tag.textContent;
            tag.replaceWith(script);
        }
        dirty = false;
        document.dispatchEvent(new Event('adoration:admin'));
    }
    function highlight(page) {
        let section = page;
        if (page.startsWith('adoration_scheduler_people_')) section = 'adoration_scheduler_people';
        else if (page === 'adoration_scheduler_add_new') section = 'adoration_scheduler_schedules';
        else if (!['dashboard','schedules','people','signups'].includes(page.slice('adoration_scheduler_'.length))) {
            section = 'adoration_scheduler_chapels';
        }
        document.querySelectorAll(sidebar + ' .wp-submenu a').forEach(link => {
            const active = new URL(link.href).searchParams.get('page') === section;
            link.classList.toggle('current', active);
            link.closest('li').classList.toggle('current', active);
            if (active) link.setAttribute('aria-current','page');
            else link.removeAttribute('aria-current');
        });
    }
    function route(url) {
        return url.origin === location.origin && url.pathname === location.pathname &&
            /^adoration_scheduler_[a-z_]+$/.test(url.searchParams.get('page') || '');
    }
    async function openPage(url, back = false) {
        pending?.abort();
        const controller = pending = new AbortController();
        const old = current();
        old.setAttribute('aria-busy','true');
        try {
            const res = await fetch(url, {credentials:'same-origin', mode:'same-origin', cache:'no-store', signal:controller.signal});
            if (!res.ok || res.redirected) throw new Error('Normal navigation required');
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            const next = doc.querySelector(view);
            if (!next) throw new Error('Missing administration page');
            if (controller.signal.aborted) return;
            for (const field of editors(old)) window.wp?.editor?.remove?.(field.id);
            window.jQuery(document).off('.adorationView');
            if (!back) {
                history.replaceState({...history.state, adorationView:true}, '', location.href);
                history.pushState({adorationView:true}, '', url);
            }
            document.title = doc.title;
            old.replaceWith(next);
            highlight(url.searchParams.get('page'));
            init(next);
            const heading = next.querySelector('h1') || next;
            heading.tabIndex = -1;
            heading.focus({preventScroll:true});
            window.scrollTo(0, 0);
        } catch (err) {
            if (!controller.signal.aborted) location.assign(url.href);
        } finally {
            if (pending === controller) old.removeAttribute('aria-busy');
        }
    }
    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
        const link = event.target.closest(links);
        if (!link || link.target || link.hasAttribute('download')) return;
        const url = new URL(link.href);
        if (!route(url) || url.hash || url.searchParams.has('action') || url.searchParams.has('_wpnonce')) return;
        event.preventDefault();
        if (canLeave()) openPage(url);
    });
    window.addEventListener('popstate', event => {
        const url = new URL(location.href);
        if (event.state?.adorationView && route(url)) openPage(url,true);
    });
    highlight(new URL(location.href).searchParams.get('page') || '');
})();
