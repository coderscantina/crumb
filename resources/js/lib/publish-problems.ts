import type { ProjectSection } from '~/lib/project-routes'

/**
 * Where each publish problem (`projects.problems.<key>`, from
 * `CompileProject` and `CompileTcf`) is fixed, so the publish review links
 * to that section. A problem missing here links to the project settings.
 */
export const PROBLEM_SECTIONS: Record<string, ProjectSection> = {
  privacyPolicy: 'settings',
  imprint: 'settings',
  tcfGroupLink: 'settings',
  tcfVendorList: 'tcf',
  tcfVendors: 'tcf',
  tcfCountry: 'tcf',
  tcfCmpList: 'tcf',
  tcfCmpUnlisted: 'tcf',
  tcfCmpDeleted: 'tcf',
  // The TCF tab holds the confirmation and links the theme's settings button.
  tcfSettingsButton: 'tcf',
  tcfLoad: 'tcf',
  tcfLayout: 'theme',
  tcfContrast: 'theme',
  tcfCss: 'theme',
  consentModeAdvanced: 'services',
}

export const problemSection = (problem: string): ProjectSection =>
  PROBLEM_SECTIONS[problem.replace(/^projects\.problems\./, '')] ?? 'settings'
