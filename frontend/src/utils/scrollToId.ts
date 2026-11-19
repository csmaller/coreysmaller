export function scrollToId(id: string) {
  const node = document.getElementById(id);
  if (!node) return;
  const root = document.documentElement;
  const previous = root.style.scrollBehavior;
  root.style.scrollBehavior = 'auto';
  const top = node.getBoundingClientRect().top + window.scrollY - 32;
  window.scrollTo(0, Math.max(0, top));
  root.style.scrollBehavior = previous;
}
