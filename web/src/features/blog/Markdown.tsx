import ReactMarkdown, { type Components } from "react-markdown";
import rehypeHighlight from "rehype-highlight";
import remarkGfm from "remark-gfm";
import { isExternalUrl, safeImageUrl, safeLinkUrl } from "./markdownUrls";
import styles from "./Markdown.module.css";

/** Hotes consideres comme « le site » : leurs liens ne s'ouvrent pas dans un nouvel onglet. */
const DEFAULT_SITE_HOSTS = ["jean-marius.fr", "www.jean-marius.fr"] as const;

type Props = Readonly<{
  source: string;
  siteHosts?: readonly string[];
}>;

const remarkPlugins = [remarkGfm];
const rehypePlugins: [
  typeof rehypeHighlight,
  { detect: false; ignoreMissing: true },
][] = [[rehypeHighlight, { detect: false, ignoreMissing: true }]];

/**
 * Markdown public, sans HTML brut (`skipHtml`, pas de `rehype-raw`) et avec une
 * liste blanche d'URL : un texte hostile ecrit par l'agent ne s'execute jamais.
 * Composant pur, sans import serveur : reutilise par l'apercu de l'admin.
 * Les titres sont decales d'un niveau : le titre de l'article reste le seul h1.
 */
export function Markdown({ source, siteHosts = DEFAULT_SITE_HOSTS }: Props) {
  const components: Components = {
    h1: ({ children }) => <h2>{children}</h2>,
    h2: ({ children }) => <h3>{children}</h3>,
    h3: ({ children }) => <h4>{children}</h4>,
    h4: ({ children }) => <h5>{children}</h5>,
    h5: ({ children }) => <h6>{children}</h6>,
    h6: ({ children }) => <h6>{children}</h6>,
    a: ({ href, title, children }) => {
      if (!href) {
        return <span>{children}</span>;
      }
      return isExternalUrl(href, siteHosts) ? (
        <a href={href} title={title} target="_blank" rel="noopener noreferrer">
          {children}
        </a>
      ) : (
        <a href={href} title={title}>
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
