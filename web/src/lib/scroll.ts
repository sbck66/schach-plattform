/**
 * Scrollt nur innerhalb des Kastens (Notation, Zugfolge), bis el sichtbar ist.
 * Anders als scrollIntoView bewegt das nie die Seite selbst – auf Tablet und Handy
 * bleibt das Brett also im Sichtfeld.
 */
export function scrollWithin(box: HTMLElement | undefined, el: HTMLElement | null | undefined): void {
  if (!box || !el) return;
  const b = box.getBoundingClientRect();
  const r = el.getBoundingClientRect();
  if (r.top < b.top) box.scrollTop -= b.top - r.top + 4;
  else if (r.bottom > b.bottom) box.scrollTop += r.bottom - b.bottom + 4;
  if (r.left < b.left) box.scrollLeft -= b.left - r.left + 4;
  else if (r.right > b.right) box.scrollLeft += r.right - b.right + 4;
}
