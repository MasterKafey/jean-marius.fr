import Link from "next/link";
import { listAdminCategories } from "@/features/articles/adminReads";
import { ArticleForm } from "@/features/articles/ArticleForm";
import { EMPTY_VALUES } from "@/features/articles/formValues";
import { requireSession } from "@/features/auth/requireSession";
import styles from "../page.module.css";

export default async function NewArticlePage() {
  const session = await requireSession("/admin/articles/nouveau");
  const categories = await listAdminCategories(session.token);

  return (
    <>
      <h1>Nouvel article</h1>
      {categories === null ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire les catégories, réessayez.
          </p>
          <Link href="/admin/articles/nouveau" className={styles.reload}>
            Recharger
          </Link>
        </div>
      ) : (
        <ArticleForm
          article={null}
          role={session.role}
          categories={categories}
          initial={EMPTY_VALUES}
        />
      )}
    </>
  );
}
