const NBSP = '\u00A0'

/** 13178600 → «131 786,00 ₽». Только целая арифметика: никаких float при работе с деньгами. */
export function money(kopecks: number, withSign = true): string {
  const negative = kopecks < 0
  const abs = Math.abs(kopecks)
  const rub = Math.floor(abs / 100)
  const kop = String(abs % 100).padStart(2, '0')
  const grouped = String(rub).replace(/\B(?=(\d{3})+(?!\d))/g, NBSP)
  return `${negative ? '−' : ''}${grouped},${kop}${withSign ? NBSP + '₽' : ''}`
}

/** plural(5, ['позиция', 'позиции', 'позиций']) → «позиций». */
export function plural(n: number, forms: [string, string, string]): string {
  const a = Math.abs(n) % 100
  const b = a % 10
  if (a > 10 && a < 20) return forms[2]
  if (b > 1 && b < 5) return forms[1]
  if (b === 1) return forms[0]
  return forms[2]
}

export const positions = (n: number) => `${n}${NBSP}${plural(n, ['позиция', 'позиции', 'позиций'])}`

const tz = 'Europe/Moscow'

/** «19 декабря» (год — если не текущий). */
export function dayMonth(iso: string, now = new Date()): string {
  const d = new Date(iso)
  const sameYear = d.getFullYear() === now.getFullYear()
  return new Intl.DateTimeFormat('ru-RU', {
    day: 'numeric',
    month: 'long',
    ...(sameYear ? {} : { year: 'numeric' }),
    timeZone: tz,
  }).format(d)
}

/** «19 декабря, 15:40». */
export function dayTime(iso: string, now = new Date()): string {
  const time = new Intl.DateTimeFormat('ru-RU', { hour: '2-digit', minute: '2-digit', timeZone: tz }).format(
    new Date(iso),
  )
  return `${dayMonth(iso, now)}, ${time}`
}

/** «19.12.2026». */
export function shortDate(iso: string): string {
  return new Intl.DateTimeFormat('ru-RU', { timeZone: tz }).format(new Date(iso))
}

/** «5–7 рабочих дней после оплаты» → «5–7 раб. дней после оплаты» для узких мест. */
export function etaShort(eta: string): string {
  return eta.replace(/рабочих (дня|дней)/u, 'раб. $1')
}
