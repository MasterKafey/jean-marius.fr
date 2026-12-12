import { getArticle } from "@/features/blog/getArticle";
import {
  POSITIONING,
  SHARE_IMAGE_SIZE,
  SHARE_IMAGE_TYPE,
  shareImage,
} from "@/features/seo/ShareImage";

export const alt = "Article de Jean Marius";
export const size = SHARE_IMAGE_SIZE;
export const contentType = SHARE_IMAGE_TYPE;

type Props = Readonly<{ params: Promise<{ slug: string }> }>;

/** Titre de l'article ; l'image par defaut si l'article est inconnu ou l'API muette. */
export default async function Image({ params }: Props) {
  const { slug } = await params;
  const article = await getArticle(slug);
  const title =
    article === null || article === "not_found" ? POSITIONING : article.title;
  return shareImage(title);
}
