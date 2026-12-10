import type { ActionState } from "./messages";
import styles from "./ArticleForm.module.css";

/**
 * Retour d'une action : succes dans `role="status"`, echec dans
 * `role="alert"`. Un conflit (409) propose « Recharger » vers la meme page,
 * sans jamais reessayer tout seul.
 */
export function ActionAlert({
  message,
  formError,
  conflict,
  reloadHref,
}: Readonly<
  Pick<ActionState<string>, "message" | "formError" | "conflict"> & {
    reloadHref: string;
  }
>) {
  return (
    <>
      <p role="status" className={styles.success}>
        {message}
      </p>
      {formError ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>{formError}</p>
          {conflict ? (
            <a href={reloadHref} className={styles.reload}>
              Recharger
            </a>
          ) : null}
        </div>
      ) : null}
    </>
  );
}
