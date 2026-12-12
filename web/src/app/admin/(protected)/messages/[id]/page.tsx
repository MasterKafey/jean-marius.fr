import Link from "next/link";
import { notFound } from "next/navigation";
import { FORBIDDEN_MESSAGE } from "@/features/articles/messages";
import { requireSession } from "@/features/auth/requireSession";
import { getContactMessage } from "@/features/messages-admin/adminReads";
import { DeleteMessage } from "@/features/messages-admin/DeleteMessage";
import { MESSAGES_READ_ERROR } from "@/features/messages-admin/labels";
import { MessageDetail } from "@/features/messages-admin/MessageDetail";
import { StatusActions } from "@/features/messages-admin/StatusActions";
import { UUID } from "@/lib/uuid";
import styles from "../../articles/page.module.css";

/** Un message de contact. Ouvrir un message ne change pas son statut. */
export default async function MessagePage({
  params,
}: Readonly<{ params: Promise<{ id: string }> }>) {
  const { id } = await params;
  if (!UUID.test(id)) {
    notFound();
  }
  const path = `/admin/messages/${id}`;
  const session = await requireSession(path);

  const message = await getContactMessage(session.token, id);
  if (message === "not_found") {
    notFound();
  }

  return (
    <>
      <p>
        <Link href="/admin/messages">Retour aux messages</Link>
      </p>
      <h1>Message</h1>
      {message === "forbidden" ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>{FORBIDDEN_MESSAGE}</p>
        </div>
      ) : message === null ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>{MESSAGES_READ_ERROR}</p>
          <a href={path} className={styles.reload}>
            Recharger
          </a>
        </div>
      ) : (
        <>
          <MessageDetail message={message} />
          <StatusActions id={message.id} status={message.status} />
          <DeleteMessage id={message.id} />
        </>
      )}
    </>
  );
}
