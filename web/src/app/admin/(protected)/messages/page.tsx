import Link from "next/link";
import { FORBIDDEN_MESSAGE } from "@/features/articles/messages";
import { requireSession } from "@/features/auth/requireSession";
import { listContactMessages } from "@/features/messages-admin/adminReads";
import {
  MESSAGE_DELETED_MESSAGE,
  MESSAGES_READ_ERROR,
  NO_SPAM_MESSAGE,
  SPAM_FILTER,
} from "@/features/messages-admin/labels";
import { MessageList } from "@/features/messages-admin/MessageList";
import { FlashStatus } from "@/lib/FlashStatus";
import styles from "../articles/page.module.css";

const LIST_PATH = "/admin/messages";
const FLASH_PARAMS = ["supprime"] as const;

/** Rechargement par une vraie navigation : l'alerte propose de relire la liste. */
function reloadHref(spam: boolean): string {
  return spam ? `${LIST_PATH}?statut=${SPAM_FILTER}` : LIST_PATH;
}

/** Messages de contact, non lus d'abord. Jean seul : l'API repond 403 a l'agent. */
export default async function MessagesPage({
  searchParams,
}: Readonly<{
  searchParams: Promise<{
    supprime?: string | string[];
    statut?: string | string[];
  }>;
}>) {
  const params = await searchParams;
  const session = await requireSession(LIST_PATH);
  // Seule la valeur connue passe a l'API ; toute autre retombe sur « Messages ».
  const spam = params.statut === SPAM_FILTER;
  const messages = await listContactMessages(
    session.token,
    spam ? SPAM_FILTER : undefined,
  );

  return (
    <>
      <div className={styles.heading}>
        <h1 className={styles.title}>Messages</h1>
      </div>

      <FlashStatus
        message={params.supprime === "1" ? MESSAGE_DELETED_MESSAGE : null}
        params={FLASH_PARAMS}
        className={styles.status}
      />

      <nav aria-label="Messages" className={styles.filters}>
        <ul className={styles.filterList}>
          <li>
            <Link
              href={LIST_PATH}
              className={styles.filter}
              aria-current={spam ? undefined : "page"}
            >
              Messages
            </Link>
          </li>
          <li>
            <Link
              href={reloadHref(true)}
              className={styles.filter}
              aria-current={spam ? "page" : undefined}
            >
              Indésirables
            </Link>
          </li>
        </ul>
      </nav>

      {messages === "forbidden" ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>{FORBIDDEN_MESSAGE}</p>
        </div>
      ) : messages === null ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>{MESSAGES_READ_ERROR}</p>
          <a href={reloadHref(spam)} className={styles.reload}>
            Recharger
          </a>
        </div>
      ) : (
        <MessageList
          messages={messages}
          emptyText={spam ? NO_SPAM_MESSAGE : undefined}
        />
      )}
    </>
  );
}
