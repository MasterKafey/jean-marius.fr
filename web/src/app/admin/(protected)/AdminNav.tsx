"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import type { Role } from "@/features/articles/lifecycle";
import styles from "./layout.module.css";

const LINKS: { href: string; label: string; ownerOnly?: boolean }[] = [
  { href: "/admin/disponibilite", label: "Disponibilité" },
  { href: "/admin/pages", label: "Pages" },
  { href: "/admin/realisations", label: "Réalisations" },
  { href: "/admin/avis", label: "Avis" },
  { href: "/admin/articles", label: "Articles" },
  { href: "/admin/categories", label: "Catégories" },
  { href: "/admin/reglages", label: "Réglages", ownerOnly: true },
];

/** Navigation de l'admin ; « Réglages » n'est montre qu'a Jean (l'API protege la route). */
export function AdminNav({ role }: Readonly<{ role: Role }>) {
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
                </Link>
              </li>
            );
          },
        )}
      </ul>
    </nav>
  );
}
