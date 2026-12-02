type Icon = App.Data.ProjectData['settingsButtonIcon']

/** What the settings button shows: the project's pick, else a cookie with TCF and the crumb mark without (`Theme::publishedTrigger()`). */
export const settingsIcon = (picked: Icon, tcf: boolean): NonNullable<Icon> =>
  picked ?? (tcf ? 'cookie' : 'crumb')
