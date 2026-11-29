/** The shapes of the CMP API v2 (IAB Tech Lab, "CMP API v2"), as far as crumb answers it. */

/** One call: command, version, callback, parameter. */
export type TcfCall = [command: string, version: unknown, callback: (value: unknown, success: boolean) => void, parameter?: unknown];

/** `__tcfapi`. IAB's stub answers a call without arguments with its queue. */
export type TcfApi = (...call: TcfCall | []) => unknown;

export interface PingReturn {
  gdprApplies: boolean;
  cmpLoaded: boolean;
  cmpStatus: "stub" | "loaded";
  displayStatus: "visible" | "hidden" | "disabled";
  apiVersion: string;
  cmpVersion?: number;
  cmpId?: number;
  gvlVersion?: number;
  tcfPolicyVersion?: number;
}

export type EventStatus = "tcloaded" | "cmpuishown" | "useractioncomplete";

type Flags = Record<number, boolean>;

export interface TcData {
  tcString: string;
  tcfPolicyVersion: number;
  cmpId: number;
  cmpVersion: number;
  gdprApplies: boolean;
  eventStatus: EventStatus;
  cmpStatus: "loaded";
  listenerId: number | undefined;
  isServiceSpecific: boolean;
  useNonStandardTexts: boolean;
  publisherCC: string;
  purposeOneTreatment: boolean;
  purpose: { consents: Flags; legitimateInterests: Flags };
  vendor: { consents: Flags; legitimateInterests: Flags; disclosedVendors: Flags };
  specialFeatureOptins: Flags;
  publisher: {
    consents: Flags;
    legitimateInterests: Flags;
    customPurpose: { consents: Flags; legitimateInterests: Flags };
    /** Per purpose and vendor the restriction type: 0 not allowed, 1 require consent, 2 require legitimate interest. */
    restrictions: Record<number, Record<number, number>>;
  };
  /** Google's Additional Consent string, on projects with ad tech providers once there is a TC string. */
  addtlConsent?: string;
}
