import { redirect } from "next/navigation";
import type { ReactNode } from "react";
import { logout } from "@/features/auth/actions";
import { getSession, LOGIN_PATH } from "@/features/auth/session";
import styles from "./layout.module.css";

const ROLE_LABELS = { owner: "Jean", agent: "Agent" } as const;

export default async function ProtectedLayout({
  children,
}: Readonly<{ children: ReactNode }>) {
  const session = await getSession();
  if (session === null) {
    redirect(LOGIN_PATH);
  }

  return (
    <>
      <header className={styles.header}>
        <p className={styles.identity}>
          <span className={styles.email}>{session.email}</span>
          <span className={styles.role}>{ROLE_LABELS[session.role]}</span>
        </p>
        <form action={logout}>
          <button type="submit" className={styles.logout}>
            Se déconnecter
          </button>
        </form>
      </header>
      <main className={styles.main}>{children}</main>
    </>
  );
}
