import {
  POSITIONING,
  SHARE_IMAGE_SIZE,
  SHARE_IMAGE_TYPE,
  shareImage,
} from "@/features/seo/ShareImage";

export const alt = "Jean Marius, architecte et techlead";
export const size = SHARE_IMAGE_SIZE;
export const contentType = SHARE_IMAGE_TYPE;

export default function Image() {
  return shareImage(POSITIONING);
}
