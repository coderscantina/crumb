/**
 * Writes packages/runtime/src/contract.ts from docs/contracts/schema.v1.json.
 * `bun scripts/types.ts --check` fails when the committed file is out of date.
 */
import { compile, type JSONSchema } from "json-schema-to-typescript";
import { paths } from "../src/paths.ts";

const banner = `/**
 * Wire formats of crumb, schema major 1. Generated from docs/contracts/schema.v1.json
 * by \`bun run types\` in packages/fixtures. Do not edit by hand.
 */`;

export async function generateContract(): Promise<string> {
  const schema: JSONSchema = await Bun.file(paths.schema).json();
  const source = await compile({ ...schema, title: "Root", description: undefined }, "Root", {
    bannerComment: banner,
    additionalProperties: false,
    unreachableDefinitions: true,
    style: { printWidth: 120 },
  });
  return source
    .replace(/\/\*\*\n \* This interface was referenced by `Root`'s JSON-Schema\n \* via the `definition` "\w+"\.\n \*\/\n/g, "")
    .replace(/\n \*\n \* This interface was referenced by `Root`'s JSON-Schema\n \* via the `definition` "\w+"\./g, "")
    .replace(/export interface Root \{\n(?:.*\n)*?\}\n/, "");
}

if (import.meta.main) {
  const source = await generateContract();
  if (process.argv.includes("--check")) {
    const current = await Bun.file(paths.contract).text().catch(() => "");
    if (current !== source) {
      console.error("contract.ts is out of date. Run `bun run types` in packages/fixtures.");
      process.exit(1);
    }
  } else {
    await Bun.write(paths.contract, source);
    console.log(`wrote ${paths.contract}`);
  }
}
