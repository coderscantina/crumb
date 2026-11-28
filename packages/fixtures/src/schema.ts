import Ajv2020, { type ValidateFunction } from "ajv/dist/2020.js";
import addFormats from "ajv-formats";
import type { Beacon, Config, LocaleFile, ScanJob, ScanResult } from "../../runtime/src/contract.ts";
import schema from "../../../docs/contracts/schema.v1.json" with { type: "json" };

/** The documents of docs/contracts/schema.v1.json, by their $defs entry. */
export interface Documents {
  Config: Config;
  Beacon: Beacon;
  LocaleFile: LocaleFile;
  ScanJob: ScanJob;
  ScanResult: ScanResult;
}

export type DocumentName = keyof Documents;

export const documentNames = ["Config", "Beacon", "LocaleFile", "ScanJob", "ScanResult"] as const satisfies DocumentName[];

const ajv = new Ajv2020({ allErrors: true, strict: true });
addFormats(ajv);
ajv.addSchema(schema);

/** A compiled validator for one document type. Its result narrows `data` to that type. */
export function validator<Name extends DocumentName>(name: Name): ValidateFunction<Documents[Name]> {
  const validate = ajv.getSchema<Documents[Name]>(`${schema.$id}#/$defs/${name}`);
  if (!validate) throw new Error(`schema.v1.json has no $defs/${name}`);
  return validate;
}

/** Validation errors as readable lines, empty when `data` is valid. */
export function schemaErrors(name: DocumentName, data: unknown): string[] {
  const validate = validator(name);
  if (validate(data)) return [];
  return (validate.errors ?? []).map((error) => `${error.instancePath || "/"} ${error.message}`);
}
