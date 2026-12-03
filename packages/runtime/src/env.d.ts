/**
 * Which loader this is (scripts/build.ts): `__TCF__` for TCF projects, `__REGIONS__` for projects that are opt-out
 * somewhere. The others leave out the code they can never reach.
 */
declare const __TCF__: boolean;
declare const __REGIONS__: boolean;
/** File name of the UI chunk, next to the project file. Set by scripts/build.ts. */
declare const __UI_FILE__: string;
/**
 * Minified CSS, set by scripts/build.ts: the default tokens, which open the banner's first cascade layer and leave it
 * open, the guardrail, which closes it, with the banner's own CSS, and the CSS of click-to-load placeholders.
 */
declare const __TOKENS_CSS__: string;
declare const __BANNER_CSS__: string;
declare const __PLACEHOLDER_CSS__: string;
/** File name of the settings button chunk, next to the project file. Set by scripts/build.ts. */
declare const __BUTTON_FILE__: string;
/** Minified CSS of the settings button, after the default tokens. Set by scripts/build.ts. */
declare const __BUTTON_CSS__: string;
/** File name of the TCF chunk, next to the project file. Set by scripts/build.ts. */
declare const __TCF_FILE__: string;
/** Minified CSS of the TCF layer. Set by scripts/build.ts. */
declare const __TCF_CSS__: string;
/** File name of the cookie information chunk, next to the project file. Set by scripts/build.ts. */
declare const __COOKIES_FILE__: string;
/** Minified CSS of the cookie information. Set by scripts/build.ts. */
declare const __COOKIES_CSS__: string;
