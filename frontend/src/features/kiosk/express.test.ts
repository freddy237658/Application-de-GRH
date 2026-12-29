import { describe, expect, it } from 'vitest'
import { isExpressNow } from './express'

// 07:45 à Douala (UTC+1) = 06:45 UTC.
const at = (utc: string) => new Date(`2026-12-29T${utc}:00Z`)

describe('Mode rapide', () => {
  it('suit les plages d’heures de pointe au fuseau de l’organisation', () => {
    const w = ['07:30-08:30', '16:30-17:30']
    expect(isExpressNow('peak', w, 'Africa/Douala', at('06:45'))).toBe(true)
    expect(isExpressNow('peak', w, 'Africa/Douala', at('07:30'))).toBe(false)
    expect(isExpressNow('peak', w, 'Africa/Douala', at('15:40'))).toBe(true)
    expect(isExpressNow('always', [], 'Africa/Douala', at('11:00'))).toBe(true)
    expect(isExpressNow('off', w, 'Africa/Douala', at('06:45'))).toBe(false)
    // Plage de nuit à cheval sur minuit.
    expect(isExpressNow('peak', ['21:45-22:15'], 'Africa/Douala', at('21:05'))).toBe(true)
  })
})
