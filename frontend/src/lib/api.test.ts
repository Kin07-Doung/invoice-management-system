import { describe, expect, it } from 'vitest'
import { apiErrorMessage } from './api'

describe('apiErrorMessage', () => {
  it('reads Laravel validation errors', () => {
    const err = {
      isAxiosError: true,
      message: 'Request failed with status code 422',
      response: { status: 422, data: { message: 'The given data was invalid.', errors: { qty: ['Qty is required'] } } },
    }
    expect(apiErrorMessage(err as never)).toContain('Qty is required')
  })

  it('reads business-rule messages', () => {
    const err = {
      isAxiosError: true,
      message: 'Request failed',
      response: { status: 422, data: { message: 'Trip is not editable', code: 'TRIP_NOT_EDITABLE' } },
    }
    expect(apiErrorMessage(err as never)).toBe('Trip is not editable')
  })

  it('falls back for plain errors', () => {
    expect(apiErrorMessage(new Error('boom'))).toBe('boom')
  })
})
