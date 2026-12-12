import type { components } from "@/lib/api/schema";
import { formatReceivedAt, replyHref } from "./labels";
import styles from "./MessageDetail.module.css";

/** Message d'un visiteur, en texte brut : jamais de HTML ni de Markdown. */
export function MessageDetail({
  message,
}: Readonly<{ message: components["schemas"]["ContactMessageView"] }>) {
  return (
    <article>
      <dl className={styles.meta}>
        <dt>De</dt>
        <dd>{message.name}</dd>
        <dt>E-mail</dt>
        <dd>{message.email}</dd>
        <dt>Objet</dt>
        <dd>{message.subject}</dd>
        <dt>Reçu le</dt>
        <dd>{formatReceivedAt(message.receivedAt)}</dd>
      </dl>
      <p className={styles.body}>{message.message}</p>
      <a
        className={styles.reply}
        href={replyHref(message.email, message.subject)}
      >
        Répondre
      </a>
    </article>
  );
}
