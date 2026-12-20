/*
 * Waiz Earn — long documents: the table of contents follows the reader.
 * On phones the contents list starts collapsed and closes after a jump.
 */
const toc = document.querySelector('[data-toc]');
if (toc) {
  const mqWide = matchMedia('(min-width: 1024px)');
  if (!mqWide.matches && !location.hash) toc.open = false;
  const links = Array.from(toc.querySelectorAll('a[href^="#"]'));
  const byId = new Map(links.map((a) => [decodeURIComponent(a.getAttribute('href').slice(1)), a]));
  links.forEach((a) => a.addEventListener('click', () => { if (!mqWide.matches) toc.open = false; }));
  if ('IntersectionObserver' in window) {
    const visible = new Set();
    const io = new IntersectionObserver((entries) => {
      entries.forEach((en) => { if (en.isIntersecting) visible.add(en.target.id); else visible.delete(en.target.id); });
      const first = links.find((a) => visible.has(decodeURIComponent(a.getAttribute('href').slice(1))));
      if (first) links.forEach((a) => a.classList.toggle('is-current', a === first));
    }, { rootMargin: '-15% 0px -60% 0px' });
    byId.forEach((_, id) => { const sec = document.getElementById(id); if (sec) io.observe(sec); });
  }
}
