/**
 * Microsoft UET Consent Mode. Only the project file of a project with UET services (`uet` in the config) has this,
 * after the loader, so other projects carry none of it. It pushes `ad_storage` denied as the default before any UET
 * tag reads the queue, then an update: at once when a stored choice grants it, and after every change. It is granted
 * while the visitor's choice allows one of those services. UET reads nothing else from Consent Mode.
 */
import type { CrumbGlobals } from "./types.ts";

const globals = self as typeof self & CrumbGlobals;
const { crumbConfig: config, crumb } = globals;
const keys = config?.uet;
if (config && crumb && keys) {
  const push = (command: "default" | "update", granted: boolean): unknown =>
    (globals.uetq ??= []).push("consent", command, { ad_storage: granted ? "granted" : "denied" });
  const granted = (): boolean => keys.some((key) => crumb.state().services[key]);
  push("default", false);
  if (granted()) push("update", true);
  crumb.onChange(() => push("update", granted()));
}
