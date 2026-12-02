"use client";

type Bs = {
  Offcanvas: { getOrCreateInstance: (el: Element) => { show: () => void } };
  Collapse: { getOrCreateInstance: (el: Element) => { toggle: () => void } };
};

/**
 * The one menu button on small screens. On phones inside the member area it opens the
 * member menu (which also holds Home, the role panel and Sign Out); otherwise it opens
 * the site links. Replaces the two stacked menu buttons the member pages used to show.
 */
export function NavToggler() {
  return (
    <button
      className="navbar-toggler border-0 px-2"
      type="button"
      aria-label="Open menu"
      onClick={() => {
        const bs = (window as unknown as { bootstrap?: Bs }).bootstrap;
        if (!bs) return;
        const member = document.getElementById("dashOffcanvas");
        const phone = window.matchMedia("(max-width: 767.98px)").matches;
        if (member && phone) {
          bs.Offcanvas.getOrCreateInstance(member).show();
        } else {
          const nav = document.getElementById("mainNav");
          if (nav) bs.Collapse.getOrCreateInstance(nav).toggle();
        }
      }}
    >
      <span className="navbar-toggler-icon" />
    </button>
  );
}
