/**
 * The `__tcfapi` stub (CMP API v2, "How does the CMP stub API work?"). Publishing inlines it into the project file of
 * TCF projects only, between the config and the loader, so it runs before any tag that calls `__tcfapi`. It answers
 * `ping`, queues every other call for the TCF module, proxies postMessage calls from nested frames, and adds the
 * `__tcfapiLocator` frame that tells those frames a CMP is here. crumb applies GDPR to all traffic of a TCF project.
 */
import type { TcfApi, TcfCall } from "./api.ts";

const globals = self as typeof self & { __tcfapi?: TcfApi };

if (!globals.__tcfapi) {
  const queue: TcfCall[] = [];
  globals.__tcfapi = (...call) => {
    if (!call.length) return queue;
    if (call[0] === "ping") call[2]?.({ gdprApplies: true, cmpLoaded: false, cmpStatus: "stub", displayStatus: "hidden", apiVersion: "2.2" }, true);
    else queue.push(call);
  };

  addEventListener("message", (event) => {
    let data: unknown = event.data;
    const text = typeof data === "string";
    try {
      if (text) data = JSON.parse(data as string);
    } catch {
      return;
    }
    const call = (data as { __tcfapiCall?: { command: string; version: number; callId: unknown; parameter?: unknown } } | null)?.__tcfapiCall;
    if (!call) return;
    globals.__tcfapi?.(
      call.command,
      call.version,
      (returnValue, success) => {
        const message = { __tcfapiReturn: { returnValue, success, callId: call.callId } };
        (event.source as Window | null)?.postMessage(text ? JSON.stringify(message) : message, "*");
      },
      call.parameter,
    );
  });

  const locate = (): void => {
    if ((frames as unknown as Record<string, unknown>).__tcfapiLocator) return;
    if (!document.body) return void setTimeout(locate, 5);
    const frame = document.createElement("iframe");
    frame.name = "__tcfapiLocator";
    frame.hidden = true;
    document.body.append(frame);
  };
  locate();
}
