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
 * Le titre de l'article reste le seul h1 : un `#` du corps devient h2, les
 * autres niveaux sont gardes tels quels (`##` pour les sections donne h2,
 * directement sous le h1, sans niveau saute).
 */
export function Markdown({ source, siteHosts = DEFAULT_SITE_HOSTS }: Props) {
  const components: Components = {
    h1: (props) => <h2 {...withoutNode(props)} />,
    h2: (props) => <h2 {...withoutNode(props)} />,
    h3: (props) => <h3 {...withoutNode(props)} />,
    h4: (props) => <h4 {...withoutNode(props)} />,
    h5: (props) => <h5 {...withoutNode(props)} />,
    h6: (props) => <h6 {...withoutNode(props)} />,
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
