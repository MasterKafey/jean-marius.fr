"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import type { Role } from "@/features/articles/lifecycle";
import { unreadLabel } from "@/features/messages-admin/labels";
import styles from "./layout.module.css";

const LINKS: { href: string; label: string; ownerOnly?: boolean }[] = [
  { href: "/admin/disponibilite", label: "Disponibilité" },
  { href: "/admin/pages", label: "Pages" },
  { href: "/admin/realisations", label: "Réalisations" },
  { href: "/admin/avis", label: "Avis" },
  { href: "/admin/messages", label: "Messages", ownerOnly: true },
  { href: "/admin/articles", label: "Articles" },
  { href: "/admin/categories", label: "Catégories" },
  { href: "/admin/reglages", label: "Réglages", ownerOnly: true },
];

/**
 * Navigation de l'admin ; « Réglages » et « Messages » ne sont montres qu'a Jean
 * (l'API protege les routes). `unread` : messages non lus, badge masque a 0 ou
 * si le compteur n'a pas pu etre lu (`null`).
 */
export function AdminNav({
  role,
  unread = null,
}: Readonly<{ role: Role; unread?: number | null }>) {
  const pathname = usePathname();

  return (
    <nav aria-label="Administration" className={styles.nav}>
      <ul className={styles.navList}>
        {LINKS.filter((link) => !link.ownerOnly || role === "owner").map(
          (link) => {
            const current =
              pathname === link.href || pathname.startsWith(`${link.href}/`);
            return (
              <li key={link.href}>
                <Link
                  href={link.href}
                  className={styles.navLink}
                  aria-current={current ? "page" : undefined}
                >
                  {link.label}
                  {link.href === "/admin/messages" &&
                  unread !== null &&
                  unread > 0 ? (
                    <>
                      <span className={styles.badge} aria-hidden="true">
                        {unread}
                      </span>
                      <span className="visually-hidden">
                        {unreadLabel(unread)}
                      </span>
                    </>
                  ) : null}
                </Link>
              </li>
            );
          },
        )}
      </ul>
    </nav>
  );
}
