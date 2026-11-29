// Passes crumb's choice to Shopify's Customer Privacy API, for Shopify's analytics and pixels.
;(() => {
  const crumb = window.crumb
  if (!crumb) return

  const send = () => {
    const privacy = window.Shopify?.customerPrivacy
    const { consentId, choices } = crumb.state()
    // Only a choice the visitor made is recorded. Before it, Shopify's settings per region apply.
    if (!privacy?.setTrackingConsent || consentId === null) return
    const consent = {
      analytics: choices.analytics,
      marketing: choices.marketing,
      preferences: choices.functional,
      // Switching marketing off is also the opt-out of sale or sharing, as in US opt-out regions.
      sale_of_data: choices.marketing,
    }
    // A category the project does not have is left out.
    const asked = Object.entries(consent).filter(([, value]) => value !== undefined)
    privacy.setTrackingConsent(Object.fromEntries(asked), () => {})
  }

  let loading = false
  const load = () => {
    if (loading || !window.Shopify?.loadFeatures) return
    loading = true
    window.Shopify.loadFeatures([{ name: 'consent-tracking-api', version: '1.0' }], (error) => {
      if (error) console.error(error)
      else send()
    })
  }

  crumb.onChange(send)
  // This runs high in <head>, where Shopify's own scripts may not be there yet.
  load()
  document.addEventListener('DOMContentLoaded', load)
  window.addEventListener('load', load)
})()
