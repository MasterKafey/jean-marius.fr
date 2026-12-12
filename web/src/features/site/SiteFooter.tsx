import { NavLink } from "./NavLink";
import {
  CONTACT,
  LEGAL_NOTICE,
  LINKEDIN_URL,
  MALT_URL,
  PRIMARY_NAV,
  SOURCE_CODE_URL,
} from "./navigation";
import styles from "./SiteFooter.module.css";

/** Pied de page : la navigation y est repetee, utilisable sans JavaScript. */
export function SiteFooter() {
  return (
    <footer className={styles.footer}>
      <div className={styles.inner}>
        <p className={styles.mention}>
          Ce site aussi est maintenu avec des agents IA, sous les mêmes
          contrôles.
        </p>
        <nav aria-label="Liens secondaires" className={styles.nav}>
          <a href={SOURCE_CODE_URL} className={styles.link}>
            Code source du site
          </a>
          <a href={MALT_URL} className={styles.link}>
            Malt
          </a>
          {LINKEDIN_URL === null ? null : (
            <a href={LINKEDIN_URL} className={styles.link}>
              LinkedIn
            </a>
          )}
          <NavLink href={LEGAL_NOTICE.href} className={styles.link}>
            {LEGAL_NOTICE.label}
          </NavLink>
        </nav>
        <nav aria-label="Pied de page" className={styles.nav}>
          {PRIMARY_NAV.map((item) => (
            <NavLink key={item.href} href={item.href} className={styles.link}>
              {item.label}
            </NavLink>
          ))}
          <NavLink href={CONTACT.href} className={styles.link}>
            {CONTACT.label}
          </NavLink>
        </nav>
      </div>
    </footer>
  );
}
