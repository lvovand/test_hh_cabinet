import { describe, expect, it } from 'vitest'
import { dayMonth, etaShort, money, plural, positions } from './format'

describe('money', () => {
  it('форматирует копейки в рубли с неразрывными пробелами', () => {
    expect(money(13178600)).toBe('131\u00A0786,00\u00A0₽')
    expect(money(203800)).toBe('2\u00A0038,00\u00A0₽')
    expect(money(90500)).toBe('905,00\u00A0₽')
    expect(money(5)).toBe('0,05\u00A0₽')
    expect(money(13834600, false)).toBe('138\u00A0346,00')
  })

  it('сумма строк равна итогу из учебных данных', () => {
    const lines = [1630400, 2896000, 492000, 455000, 588000, 371000, 152000, 4870000, 1724200]
    expect(money(lines.reduce((a, b) => a + b, 0))).toBe('131\u00A0786,00\u00A0₽')
  })
})

describe('plural', () => {
  it.each([
    [1, 'позиция'],
    [2, 'позиции'],
    [5, 'позиций'],
    [11, 'позиций'],
    [22, 'позиции'],
  ])('%i → %s', (n, word) => {
    expect(plural(n, ['позиция', 'позиции', 'позиций'])).toBe(word)
  })

  it('склеивает число и слово', () => {
    expect(positions(9)).toBe('9\u00A0позиций')
  })
})

describe('даты и сроки', () => {
  it('день и месяц без года в текущем году', () => {
    expect(dayMonth('2026-12-19T10:14:00+03:00', new Date('2026-12-20'))).toBe('19 декабря')
    expect(dayMonth('2025-12-19T10:14:00+03:00', new Date('2026-12-20'))).toBe('19 декабря 2025 г.')
  })

  it('сокращает срок', () => {
    expect(etaShort('5–7 рабочих дней после оплаты')).toBe('5–7 раб. дней после оплаты')
  })
})
