import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { KioskHomePage } from './KioskHomePage'

describe('KioskHomePage', () => {
  it("invite l'employé à présenter son badge", () => {
    render(<KioskHomePage />)
    expect(screen.getByText('Présentez votre badge devant la caméra')).toBeInTheDocument()
    expect(screen.getByLabelText('Heure')).toBeInTheDocument()
  })
})
