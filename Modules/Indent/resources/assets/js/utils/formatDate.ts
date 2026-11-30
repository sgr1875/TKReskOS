const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

/**
 * Shows a date as DD / MMM / YYYY, e.g. 25 / Nov / 2026.
 * Reads the date part straight from the string, so no timezone shift can move the day.
 */
export function formatIndentDate(value: string | null | undefined): string {
  if (!value) return '—'

  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value)

  if (!match) return value

  return `${match[3]} / ${MONTHS[Number(match[2]) - 1]} / ${match[1]}`
}

/** DD / MMM / YYYY HH:mm, e.g. 25 / Nov / 2026 15:00. Time is taken from the string as written. */
export function formatIndentDateTime(value: string | null | undefined): string {
  const date = formatIndentDate(value)
  const time = /[T ](\d{2}:\d{2})/.exec(value ?? '')

  return time && date !== '—' ? `${date} ${time[1]}` : date
}
