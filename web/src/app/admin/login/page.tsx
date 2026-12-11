import { LoginForm } from "./LoginForm";

export default async function LoginPage({
  searchParams,
}: Readonly<{ searchParams: Promise<{ next?: string | string[] }> }>) {
  const { next } = await searchParams;

  return (
    <main id="contenu" style={{ padding: "1rem" }}>
      <h1>Connexion</h1>
      <LoginForm next={typeof next === "string" ? next : ""} />
    </main>
  );
}
