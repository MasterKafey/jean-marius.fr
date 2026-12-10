import { useSyncExternalStore } from "react";

const noopSubscribe = () => () => {};

/**
 * `false` au rendu serveur et a l'hydratation, `true` une fois le client monte.
 * Sert a desactiver les boutons tant qu'un envoi natif contournerait l'action.
 */
export function useMounted(): boolean {
  return useSyncExternalStore(
    noopSubscribe,
    () => true,
    () => false,
  );
}
