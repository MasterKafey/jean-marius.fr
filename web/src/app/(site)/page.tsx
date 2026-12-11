import styles from "./page.module.css";

// Accueil provisoire : les blocs de la page Accueil arrivent avec la Task 11.
// Le badge de disponibilite est dans l'en-tete du site.
export default function Home() {
  return (
    <main id="contenu" className={styles.main}>
      <h1 className={styles.name}>Jean Marius</h1>
      <p className={styles.tagline}>
        J&apos;installe l&apos;ingénierie assistée par agents dans les équipes
        produit, avec une qualité outillée et non promise.
      </p>
      <a className={styles.contact} href="mailto:jean.marius@dyosis.com">
        Me contacter
      </a>
    </main>
  );
}
