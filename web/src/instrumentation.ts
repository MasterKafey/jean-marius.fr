/**
 * Execute au demarrage du serveur, jamais pendant `next build`. Le controle
 * vit dans un module reserve a Node, car il quitte le processus.
 */
export async function register(): Promise<void> {
  if (
    process.env.NODE_ENV === "production" &&
    process.env.NEXT_RUNTIME === "nodejs"
  ) {
    const { assertSiteUrl } = await import("./instrumentation.node");
    assertSiteUrl();
  }
}
