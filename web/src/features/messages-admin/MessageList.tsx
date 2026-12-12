import Link from "next/link";
import type { components } from "@/lib/api/schema";
import styles from "@/app/admin/(protected)/articles/page.module.css";
import { formatReceivedAt, statusLabel } from "./labels";

/** Messages dans l'ordre de l'API ; le statut est toujours en texte. */
export function MessageList({
  messages,
  emptyText = "Aucun message.",
}: Readonly<{
  messages: components["schemas"]["ContactMessageView"][];
  emptyText?: string;
}>) {
  if (messages.length === 0) {
    return <p>{emptyText}</p>;
  }
  return (
    <table className={styles.table}>
      <thead>
        <tr>
          <th scope="col">Statut</th>
          <th scope="col">Nom</th>
          <th scope="col">Objet</th>
          <th scope="col">Reçu le</th>
        </tr>
      </thead>
      <tbody>
        {messages.map((message) => (
          <tr key={message.id}>
            <td data-label="Statut">{statusLabel(message.status)}</td>
            <td data-label="Nom">{message.name}</td>
            <th scope="row" className={styles.cellTitle}>
              <Link
                href={`/admin/messages/${message.id}`}
                className={styles.link}
              >
                {message.subject}
              </Link>
            </th>
            <td data-label="Reçu le">{formatReceivedAt(message.receivedAt)}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
