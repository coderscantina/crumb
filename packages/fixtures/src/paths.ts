import { fileURLToPath } from "node:url";

const at = (path: string) => fileURLToPath(new URL(path, import.meta.url));

export const paths = {
  schema: at("../../../docs/contracts/schema.v1.json"),
  contract: at("../../runtime/src/contract.ts"),
  fixtures: at("../"),
};
