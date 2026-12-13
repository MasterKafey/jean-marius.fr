import "server-only";
import { headers } from "next/headers";
import { clientIpFrom } from "./clientIp";

/**
 * En-tetes de confiance pour les limites de debit de l'API (contact, defi
 * ALTCHA et connexion) : l'IP du visiteur et le secret partage avec l'API.
 * Sans secret ou sans IP, aucun : l'API compte alors l'IP de la requete
 * (celle du front).
 */
export async function proxyHeaders(): Promise<{
  "X-Client-Ip"?: string;
  "X-Contact-Proxy-Key"?: string;
}> {
  const secret = process.env.CONTACT_PROXY_SECRET;
  if (!secret) {
    return {};
  }
  const ip = clientIpFrom((await headers()).get("x-forwarded-for"));
  if (ip === null) {
    return {};
  }
  return { "X-Client-Ip": ip, "X-Contact-Proxy-Key": secret };
}
