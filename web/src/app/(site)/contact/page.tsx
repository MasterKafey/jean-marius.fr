import type { Metadata } from "next";
import { connection } from "next/server";
import { AvailabilityBadge } from "@/features/availability/AvailabilityBadge";
import { ContactForm } from "@/features/contact/ContactForm";
import { getFormToken } from "@/features/contact/formToken";
import { BlockList } from "@/features/pages/BlockList";
import { getPage } from "@/features/pages/getPage";
import {
  PAGE_LABELS,
  availabilityFor,
  pageMetadata,
} from "@/features/pages/sitePage";
import { LINKEDIN_URL, MALT_URL } from "@/features/site/navigation";
import styles from "./page.module.css";

export function generateMetadata(): Promise<Metadata> {
  return pageMetadata("contact");
}

/**
 * Page de contact, rendue a chaque requete : le jeton du formulaire doit etre
 * frais. Elle reste affichable sans API (titre par defaut, formulaire
 * desactive avec un renvoi vers Malt) : c'est le dernier moyen de joindre Jean.
 * Ordre : blocs saisis par Jean, formulaire et phrase sur les donnees,
 * disponibilite, profils.
 */
export default async function ContactPage() {
  await connection();
  const [page, token] = await Promise.all([getPage("contact"), getFormToken()]);
  const blocks = page?.blocks ?? [];
  const [blockAvailability, badge] = await Promise.all([
    page ? availabilityFor(page) : null,
    AvailabilityBadge({}),
  ]);

  return (
    <main id="contenu">
      {blocks.length === 0 ? (
        <div className={styles.wrap}>
          <h1 className={styles.title}>{PAGE_LABELS.contact}</h1>
        </div>
      ) : (
        <BlockList
          blocks={blocks}
          label={PAGE_LABELS.contact}
          availability={blockAvailability}
        />
      )}
      <div className={styles.wrap}>
        <ContactForm token={token} />
        {badge}
        <nav aria-label="Profils" className={styles.profiles}>
          <a href={MALT_URL} className={styles.profile}>
            Malt
          </a>
          {LINKEDIN_URL === null ? null : (
            <a href={LINKEDIN_URL} className={styles.profile}>
              LinkedIn
            </a>
          )}
        </nav>
      </div>
    </main>
  );
}
