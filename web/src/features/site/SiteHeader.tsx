import { MobileMenu } from "./MobileMenu";
import { NavLink } from "./NavLink";
import { CONTACT, PRIMARY_NAV, SITE_OWNER } from "./navigation";
import styles from "./SiteHeader.module.css";

/**
 * En-tete public. Navigation complete a partir de 48rem ; en dessous, un
 * « Contact » et le menu mobile. Pas de disponibilite ici : elle vit dans la
 * signature de l'accroche et dans l'appel a l'action.
 */
export function SiteHeader() {
  return (
    <header className={`site-header ${styles.header}`}>
      <div className={styles.inner}>
        <NavLink href="/" className={styles.logo}>
          {SITE_OWNER}
        </NavLink>
        <nav aria-label="Navigation principale" className={styles.full}>
          {PRIMARY_NAV.map((item) => (
            <NavLink key={item.href} href={item.href} className={styles.link}>
              {item.label}
            </NavLink>
          ))}
          <NavLink href={CONTACT.href} className={styles.contact}>
            {CONTACT.label}
          </NavLink>
        </nav>
        <NavLink
          href={CONTACT.href}
          className={`${styles.contact} ${styles.mobileContact}`}
        >
          {CONTACT.label}
        </NavLink>
        <MobileMenu />
      </div>
    </header>
  );
}
