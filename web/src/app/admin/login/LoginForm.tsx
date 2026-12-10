"use client";

import { useActionState } from "react";
import { login, type LoginState } from "@/features/auth/actions";
import styles from "./LoginForm.module.css";

const INITIAL_STATE: LoginState = { error: null, email: "" };

export function LoginForm({ next }: Readonly<{ next: string }>) {
  const [state, action, pending] = useActionState(login, INITIAL_STATE);

  return (
    <form action={action} className={styles.form}>
      <input type="hidden" name="next" value={next} />
      <div className={styles.field}>
        <label htmlFor="email" className={styles.label}>
          E-mail
        </label>
        <input
          id="email"
          name="email"
          type="email"
          autoComplete="username"
          required
          className={styles.input}
          defaultValue={state.email}
        />
      </div>
      <div className={styles.field}>
        <label htmlFor="password" className={styles.label}>
          Mot de passe
        </label>
        <input
          id="password"
          name="password"
          type="password"
          autoComplete="current-password"
          required
          className={styles.input}
        />
      </div>
      <button type="submit" className={styles.button} disabled={pending}>
        Se connecter
      </button>
      {state.error ? (
        <p role="alert" className={styles.error}>
          {state.error}
        </p>
      ) : null}
    </form>
  );
}
