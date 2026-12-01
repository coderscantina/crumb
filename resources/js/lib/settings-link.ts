/**
 * A link that opens the cookie settings, for a site's footer. It calls the
 * runtime's public `crumb.open()`, so it costs the banner no bytes.
 */
export const settingsLink = (text: string): string =>
  `<a href="#" onclick="crumb.open();return false">${text}</a>`
