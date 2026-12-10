import { notFound } from "next/navigation";
import { requireSession } from "@/features/auth/requireSession";
import { getSettings } from "@/features/settings/getSettings";
import { SettingsForm } from "@/features/settings/SettingsForm";
import styles from "../articles/page.module.css";

const PATH = "/admin/reglages";

/**
 * Reglages, reserves a Jean. Pour l'agent la page n'existe pas (404) : il ne
 * peut pas la decouvrir, et l'API refuse de toute facon l'ecriture (403).
 */
export default async function SettingsPage() {
  const session = await requireSession(PATH);
  if (session.role !== "owner") {
    notFound();
  }
  const settings = await getSettings(session.token);

  return (
    <>
      <h1>Réglages</h1>
      {settings === null ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire les réglages, réessayez.
          </p>
          <a href={PATH} className={styles.reload}>
            Recharger
          </a>
        </div>
      ) : (
        <SettingsForm agentCanPublish={settings.agentCanPublish} />
      )}
    </>
  );
}
