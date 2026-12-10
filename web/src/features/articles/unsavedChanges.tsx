"use client";

import {
  createContext,
  useContext,
  useMemo,
  useState,
  type ReactNode,
} from "react";

type UnsavedChanges = {
  dirty: boolean;
  setDirty: (dirty: boolean) => void;
};

const NO_TRACKING: UnsavedChanges = { dirty: false, setDirty: () => {} };

const UnsavedChangesContext = createContext<UnsavedChanges>(NO_TRACKING);

/**
 * Partage entre le formulaire d'article et ses actions de cycle de vie le fait
 * que le formulaire a des modifications non enregistrees : les actions
 * portent sur l'etat enregistre, pas sur la saisie en cours.
 */
export function UnsavedChangesProvider({
  children,
}: Readonly<{ children: ReactNode }>) {
  const [dirty, setDirty] = useState(false);
  const value = useMemo(() => ({ dirty, setDirty }), [dirty]);
  return (
    <UnsavedChangesContext.Provider value={value}>
      {children}
    </UnsavedChangesContext.Provider>
  );
}

export function useUnsavedChanges(): UnsavedChanges {
  return useContext(UnsavedChangesContext);
}
