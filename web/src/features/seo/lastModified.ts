/** Le plus tardif de `updatedAt` et `publishedAt` : une publication programmee ne touche pas `updatedAt`. */
export function lastModified(item: {
  updatedAt: string;
  publishedAt: string;
}): string {
  return Date.parse(item.publishedAt) > Date.parse(item.updatedAt)
    ? item.publishedAt
    : item.updatedAt;
}
