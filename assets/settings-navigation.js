(function () {
    'use strict';
    const links = Array.from(document.querySelectorAll('.rwc-nav a'));
    if (!links.length) return;
    const sections = links.map(link => document.getElementById(link.hash.slice(1)));
    let scheduled = false;
    function update() {
        const offset = (document.getElementById('wpadminbar')?.offsetHeight || 0) + 32;
        let current = 0;
        sections.forEach((section, index) => {
            if (section.getBoundingClientRect().top <= offset) current = index;
        });
        if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) {
            const target = links.findIndex(link => link.hash === window.location.hash);
            current = target >= 0 && sections[target].getBoundingClientRect().top >= offset - 8
                ? target : links.length - 1;
        }
        links.forEach((link, index) => {
            if (index === current) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
        });
        scheduled = false;
    }
    function schedule() {
        if (!scheduled) {
            scheduled = true;
            window.requestAnimationFrame(update);
        }
    }
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    window.addEventListener('hashchange', schedule);
    update();
}());
