import { WebAuthnError } from '@simplewebauthn/browser'

/**
 * The person closed the browser's passkey prompt, or a newer ceremony
 * replaced this one. Neither is worth an error message.
 */
export const passkeyCancelled = (error: unknown): boolean =>
  error instanceof WebAuthnError &&
  (error.code === 'ERROR_CEREMONY_ABORTED' ||
    (error.cause instanceof Error && error.cause.name === 'NotAllowedError'))
