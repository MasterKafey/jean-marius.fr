"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import type { MouseEventHandler, ReactNode } from "react";
import { isCurrentSection } from "./navigation";

/** Lien interne qui porte `aria-current="page"` sur sa section. */
export function NavLink({
  href,
  className,
  onClick,
  children,
}: Readonly<{
  href: string;
  className?: string;
  onClick?: MouseEventHandler<HTMLAnchorElement>;
  children: ReactNode;
}>) {
  const current = isCurrentSection(usePathname(), href);
  return (
    <Link
      href={href}
      className={className}
      onClick={onClick}
      aria-current={current ? "page" : undefined}
    >
      {children}
    </Link>
  );
}
