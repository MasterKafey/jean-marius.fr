import { getCaseStudy } from "@/features/portfolio/getCaseStudy";
import {
  POSITIONING,
  SHARE_IMAGE_SIZE,
  SHARE_IMAGE_TYPE,
  shareImage,
} from "@/features/seo/ShareImage";

export const alt = "Réalisation de Jean Marius";
export const size = SHARE_IMAGE_SIZE;
export const contentType = SHARE_IMAGE_TYPE;

type Props = Readonly<{ params: Promise<{ slug: string }> }>;

/** Titre de l'etude de cas ; l'image par defaut si elle est inconnue ou l'API muette. */
export default async function Image({ params }: Props) {
  const { slug } = await params;
  const caseStudy = await getCaseStudy(slug);
  const title =
    caseStudy === null || caseStudy === "not_found"
      ? POSITIONING
      : caseStudy.title;
  return shareImage(title);
}
