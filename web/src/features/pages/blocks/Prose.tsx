import { Markdown } from "@/features/blog/Markdown";
import s from "./section.module.css";

/** Markdown d'un bloc : ses titres commencent a h3, sous le h2 du bloc. */
export function Prose({
  source,
  className,
}: Readonly<{ source: string; className?: string }>) {
  return (
    <div className={className ? `${s.prose} ${className}` : s.prose}>
      <Markdown source={source} headingBase={3} />
    </div>
  );
}
