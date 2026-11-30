/**
 * A banner experiment (decision 0024). Only the project file of a project that runs one has this, between the config
 * (and the TCF core) and the loader, so other projects carry none of it. It picks the consent ID of a visitor without
 * a stored choice and with it the variant, before the loader reads the config. Variant b swaps in its theme and its
 * locale files at `<locales.base>b/<locale>.json`. The loader takes the consent ID and the variant from
 * `__crumbExperiment`.
 */
import type { Mode, Variant } from "./contract.ts";
import { read, uuid } from "./state.ts";
import type { CrumbGlobals } from "./types.ts";
import { assign } from "./variant.ts";

const globals = self as typeof self & CrumbGlobals;
const config = globals.crumbConfig;
const experiment = config?.experiment;
if (config && experiment && !globals.crumb) {
  const stored = read(config.cookieDomain, config.state);
  const id = stored?.id ?? uuid();
  const variant = assign(experiment, stored, id);
  if (variant === "b") {
    config.theme = experiment.theme;
    config.locales.base += "b/";
  }
  // Only a visitor without a stored choice answers the variant they first saw. Opt-out with GPC rejects without a banner.
  let answering = stored ? undefined : variant;
  globals.__crumbExperiment = {
    id,
    variant: (mode: Mode, gpc: boolean): Variant | undefined => {
      const answered = mode === "opt-out" && gpc ? undefined : answering;
      answering = undefined;
      return answered;
    },
  };
}
