import type { ReactNode } from "react";
import { SiteFooter } from "@/features/site/SiteFooter";
import { SiteHeader } from "@/features/site/SiteHeader";

// Gabarit public : `/`, `/articles/**` et les pages a venir. L'admin reste
// hors de ce groupe, sans en-tete public ni badge.
export default function SiteLayout({
  children,
}: Readonly<{ children: ReactNode }>) {
  return (
    <div className="site-shell">
      <SiteHeader />
      {children}
      <SiteFooter />
    </div>
  );
}
