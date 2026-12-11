import ReactMarkdown, { type Components } from "react-markdown";
import rehypeHighlight from "rehype-highlight";
import remarkGfm from "remark-gfm";
import {
  isExternalUrl,
  safeImageUrl,
  safeLinkUrl,
  SITE_HOSTS,
} from "./markdownUrls";
import styles from "./Markdown.module.css";

type HeadingTag = "h2" | "h3" | "h4" | "h5" | "h6";

type Props = Readonly<{
  source: string;
  siteHosts?: readonly string[];
  /** Niveau du premier titre du texte : 2 sous le h1 d'un article, 3 dans un bloc titre en h2. */
  headingBase?: 2 | 3;
}>;

const remarkPlugins = [remarkGfm];
const rehypePlugins: [
  typeof rehypeHighlight,
  { detect: false; ignoreMissing: true },
][] = [[rehypeHighlight, { detect: false, ignoreMissing: true }]];

/** Retire `node` (AST interne) pour reporter id, className, aria-*, data-* sur l'element. */
function withoutNode<T extends { node?: unknown }>(props: T): Omit<T, "node"> {
  // eslint-disable-next-line @typescript-eslint/no-unused-vars
  const { node, ...rest } = props;
  return rest;
}

/**
 * Markdown public, sans HTML brut (`skipHtml`, pas de `rehype-raw`) et avec une
 * liste blanche d'URL : un texte hostile ecrit par l'agent ne s'execute jamais.
 * Composant pur, sans import serveur : reutilise par l'apercu de l'admin.
 * Le titre de la page reste le seul h1 : un titre du texte plus haut que
 * `headingBase` y est ramene, les autres niveaux sont gardes tels quels. Avec
 * la base 2 (article), `#` et `##` donnent h2, directement sous le h1 ; avec
 * la base 3 (bloc de page), `#`, `##` et `###` donnent h3, sous le h2 du bloc.
 */
export function Markdown({
  source,
  siteHosts = SITE_HOSTS,
  headingBase = 2,
}: Props) {
  const tag = (level: number): HeadingTag =>
    `h${Math.min(6, Math.max(level, headingBase))}` as HeadingTag;
  const heading = (level: number): Components["h1"] =>
    function Heading(props) {
      const Tag = tag(level);
      return <Tag {...withoutNode(props)} />;
    };
  const components: Components = {
    h1: heading(1),
    h2: heading(2),
    h3: heading(3),
    h4: heading(4),
    h5: heading(5),
    h6: heading(6),
    a: (props) => {
      const { href, children, ...rest } = withoutNode(props);
      if (!href) {
        return <span>{children}</span>;
      }
      return isExternalUrl(href, siteHosts) ? (
        <a {...rest} href={href} target="_blank" rel="noopener noreferrer">
          {children}
        </a>
      ) : (
        <a {...rest} href={href}>
          {children}
        </a>
      );
    },
    img: ({ src, alt, title }) =>
      typeof src === "string" && src !== "" ? (
        <span className={styles.figure}>
          {/* eslint-disable-next-line @next/next/no-img-element -- URL arbitraire du Markdown, deja filtree */}
          <img src={src} alt={alt ?? ""} title={title} loading="lazy" />
        </span>
      ) : null,
    pre: ({ children }) => (
      // Zone defilante : atteignable au clavier.
      <pre tabIndex={0}>{children}</pre>
    ),
    table: ({ children }) => (
      <div className={styles.table}>
        <table>{children}</table>
      </div>
    ),
  };

  return (
    <div className={styles.markdown}>
      <ReactMarkdown
        skipHtml
        remarkPlugins={remarkPlugins}
        rehypePlugins={rehypePlugins}
        components={components}
        remarkRehypeOptions={{
          footnoteLabel: "Notes",
          footnoteBackLabel: (index) => `Retour à la référence ${index + 1}`,
        }}
        urlTransform={(url, key, node) =>
          key === "src" && node.tagName === "img"
            ? safeImageUrl(url)
            : safeLinkUrl(url)
        }
      >
        {source}
      </ReactMarkdown>
    </div>
  );
}
