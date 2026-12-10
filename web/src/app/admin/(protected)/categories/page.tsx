import { listAdminCategories } from "@/features/articles/adminReads";
import { requireSession } from "@/features/auth/requireSession";
import { CategoryManager } from "@/features/categories/CategoryManager";
import styles from "../articles/page.module.css";

const PATH = "/admin/categories";

export default async function CategoriesPage() {
  const session = await requireSession(PATH);
  const categories = await listAdminCategories(session.token);

  return (
    <>
      <h1>Catégories</h1>
      {categories === null ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire les catégories, réessayez.
          </p>
          <a href={PATH} className={styles.reload}>
            Recharger
          </a>
        </div>
      ) : (
        <CategoryManager categories={categories} role={session.role} />
      )}
    </>
  );
}
