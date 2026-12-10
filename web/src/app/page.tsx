import { AvailabilityBadge } from "@/features/availability/AvailabilityBadge";
import styles from "./page.module.css";

// Accueil provisoire, en attendant le plan 4 (formulaire de contact).
export default function Home() {
  return (
    <main className={styles.main}>
      <h1 className={styles.name}>Jean Marius</h1>
      <p className={styles.tagline}>
        J&apos;installe l&apos;ingénierie assistée par agents dans les équipes
        produit, avec une qualité outillée et non promise.
      </p>
      <section aria-label="Disponibilité">
        <AvailabilityBadge />
      </section>
      <a className={styles.contact} href="mailto:jean.marius@dyosis.com">
        Me contacter
      </a>
    </main>
  );
}
