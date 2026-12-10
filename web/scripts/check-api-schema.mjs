// Echoue si src/lib/api/schema.d.ts n'est plus synchronise avec ../api/openapi.json.
// Script Node (et non shell) pour fonctionner a l'identique sous Windows et Linux.
import { spawnSync } from "node:child_process";
import { mkdtempSync, readFileSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const committed = path.join(root, "src/lib/api/schema.d.ts");
const spec = path.join(root, "../api/openapi.json");
const bin = path.join(root, "node_modules/openapi-typescript/bin/cli.js");

/** Genere les types dans `tmp` et les compare aux types commites ; renvoie le code de sortie. */
function check(tmp) {
  const generated = path.join(tmp, "schema.d.ts");
  const result = spawnSync(process.execPath, [bin, spec, "-o", generated], {
    cwd: root,
    encoding: "utf8",
  });
  if (result.error || result.status !== 0) {
    // `result.error` : le processus n'a pas pu etre lance (sorties vides).
    if (result.error) {
      console.error(result.error);
    }
    console.error(result.stdout, result.stderr);
    console.error("qa:api: la generation des types a echoue.");
    return 1;
  }

  const normalize = (file) => readFileSync(file, "utf8").replace(/\r\n/g, "\n");
  if (normalize(generated) !== normalize(committed)) {
    console.error(
      "qa:api: src/lib/api/schema.d.ts n'est pas a jour avec api/openapi.json. Lancer `pnpm api:generate` et committer le resultat.",
    );
    return 1;
  }
  console.log("qa:api: schema.d.ts est a jour.");
  return 0;
}

// Jamais de process.exit() avant le nettoyage : il quitterait sans executer
// `finally` et laisserait le dossier temporaire derriere lui.
const tmp = mkdtempSync(path.join(tmpdir(), "openapi-ts-"));
try {
  process.exitCode = check(tmp);
} catch (error) {
  console.error(error);
  process.exitCode = 1;
} finally {
  rmSync(tmp, { recursive: true, force: true });
}
