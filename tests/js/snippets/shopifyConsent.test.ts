import { beforeEach, describe, expect, it, vi } from 'vitest'

import snippet from '~/snippets/shopify-consent.js?raw'

type Choices = Record<string, boolean>

/** The parts of `window.crumb` the snippet uses, with a choice the test can change. */
function fakeCrumb(consentId: string | null, choices: Choices) {
  let state = { consentId, choices }
  let listener = () => {}
  return {
    state: () => state,
    onChange: (next: () => void) => (listener = next),
    choose(next: Choices) {
      state = { consentId: 'visitor', choices: next }
      listener()
    },
  }
}

const all = (value: boolean): Choices => ({ functional: value, analytics: value, marketing: value })
const shopified = (value: boolean) => ({
  analytics: value,
  marketing: value,
  preferences: value,
  sale_of_data: value,
})

const setTrackingConsent = vi.fn()
const loadFeatures = vi.fn(
  (_features: { name: string; version: string }[], done: (error?: Error) => void) => {
    Object.assign(window.Shopify!, { customerPrivacy: { setTrackingConsent } })
    done()
  }
)

declare global {
  interface Window {
    crumb?: ReturnType<typeof fakeCrumb>
    Shopify?: { loadFeatures: typeof loadFeatures }
  }
}

function run(crumb: ReturnType<typeof fakeCrumb>) {
  window.crumb = crumb
  new Function(snippet)()
}

const sent = () => setTrackingConsent.mock.calls.map(([consent]) => consent)

beforeEach(() => {
  vi.clearAllMocks()
  window.Shopify = { loadFeatures }
})

describe('Shopify consent bridge', () => {
  it('records nothing before a choice, then accept, and withdrawal', () => {
    const crumb = fakeCrumb(null, all(false))
    run(crumb)

    expect(loadFeatures.mock.calls[0]?.[0]).toEqual([
      { name: 'consent-tracking-api', version: '1.0' },
    ])
    expect(sent()).toEqual([])

    crumb.choose(all(true))
    crumb.choose(all(false))

    expect(sent()).toEqual([shopified(true), shopified(false)])
  })

  it('records a reject', () => {
    const crumb = fakeCrumb(null, all(false))
    run(crumb)

    crumb.choose(all(false))

    expect(sent()).toEqual([shopified(false)])
  })

  // The runtime reloads the page when a script that ran is revoked, so no change event reaches the old page.
  it('sends the stored choice on load, which is how a withdrawal arrives after a reload', () => {
    run(fakeCrumb('visitor', all(false)))

    expect(sent()).toEqual([shopified(false)])
  })

  it('maps each category to its own purpose and leaves out the ones the project lacks', () => {
    run(fakeCrumb('visitor', { analytics: true, marketing: false, social: true }))

    expect(sent()).toStrictEqual([{ analytics: true, marketing: false, sale_of_data: false }])
  })

  it('waits for Shopify when its scripts come after the snippet', () => {
    window.Shopify = undefined
    run(fakeCrumb('visitor', all(true)))
    expect(sent()).toEqual([])

    window.Shopify = { loadFeatures }
    document.dispatchEvent(new Event('DOMContentLoaded'))

    expect(sent()).toEqual([shopified(true)])
  })
})
