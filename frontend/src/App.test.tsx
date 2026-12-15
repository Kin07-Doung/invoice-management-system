import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import './lib/i18n'
import App from './App'

describe('App smoke', () => {
  it('renders the driver login at /driver without a token', async () => {
    window.history.pushState({}, '', '/driver')
    render(<App />)
    expect(await screen.findByText('CKB Driver')).toBeTruthy()
    expect(screen.getByText(/Sign in with your driver/i)).toBeTruthy()
  })
})
