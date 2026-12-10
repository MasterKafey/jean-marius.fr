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

const tmp = mkdtempSync(path.join(tmpdir(), "openapi-ts-"));
const generated = path.join(tmp, "schema.d.ts");

try {
  const result = spawnSync(process.execPath, [bin, spec, "-o", generated], {
    cwd: root,
    encoding: "utf8",
  });
  if (result.status !== 0) {
    console.error(result.stdout, result.stderr);
    console.error("qa:api: la generation des types a echoue.");
    process.exit(1);
  }

  const normalize = (file) => readFileSync(file, "utf8").replace(/\r\n/g, "\n");
  if (normalize(generated) !== normalize(committed)) {
    console.error(
      "qa:api: src/lib/api/schema.d.ts n'est pas a jour avec api/openapi.json. Lancer `pnpm api:generate` et committer le resultat.",
    );
    process.exit(1);
  }
  console.log("qa:api: schema.d.ts est a jour.");
} finally {
  rmSync(tmp, { recursive: true, force: true });
}
