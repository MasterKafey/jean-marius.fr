import type { ReactNode } from "react";
import { logout } from "@/features/auth/actions";
import { requireSession } from "@/features/auth/requireSession";
import { countUnreadMessages } from "@/features/messages-admin/adminReads";
import { AdminNav } from "./AdminNav";
import styles from "./layout.module.css";

const ROLE_LABELS = { owner: "Jean", agent: "Agent" } as const;

export default async function ProtectedLayout({
  children,
}: Readonly<{ children: ReactNode }>) {
  // Le layout ne connait pas son URL : `requireSession` prend le chemin
  // transmis par `proxy.ts`. Chaque page et chaque action verifient aussi.
  const session = await requireSession();
  // Le compteur est reserve a Jean : l'agent n'appelle jamais cette route.
  const unread =
    session.role === "owner" ? await countUnreadMessages(session.token) : null;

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
        <AdminNav role={session.role} unread={unread} />
      </header>
      <main id="contenu" className={styles.main}>
        {children}
      </main>
    </>
  );
}
