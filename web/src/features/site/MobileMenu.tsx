"use client";

import { useEffect, useRef, useState } from "react";
import { NavLink } from "./NavLink";
import { PRIMARY_NAV } from "./navigation";
import styles from "./MobileMenu.module.css";

/**
 * Menu des petits ecrans. Pas de piege du focus : le menu s'insere dans le
 * flux sous l'en-tete, la page reste atteignable au clavier. Sans JavaScript,
 * la navigation du pied de page prend le relais.
 */
export function MobileMenu() {
  const [open, setOpen] = useState(false);
  const buttonRef = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    if (!open) {
      return;
    }
    function onKeyDown(event: KeyboardEvent) {
      if (event.key === "Escape") {
        setOpen(false);
        buttonRef.current?.focus();
      }
    }
    document.addEventListener("keydown", onKeyDown);
    return () => document.removeEventListener("keydown", onKeyDown);
  }, [open]);

  return (
    <>
      <button
        ref={buttonRef}
        type="button"
        className={styles.button}
        aria-expanded={open}
        aria-controls="menu-mobile"
        onClick={() => setOpen((value) => !value)}
      >
        {open ? "Fermer" : "Menu"}
      </button>
      <nav
        id="menu-mobile"
        aria-label="Navigation principale"
        className={styles.menu}
        hidden={!open}
      >
        <ul role="list" className={styles.list}>
          {PRIMARY_NAV.map((item) => (
            <li key={item.href}>
              <NavLink
                href={item.href}
                className={styles.link}
                onClick={() => setOpen(false)}
              >
                {item.label}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
    </>
  );
}
