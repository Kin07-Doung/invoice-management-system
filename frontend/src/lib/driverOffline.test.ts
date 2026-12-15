import { AxiosError, AxiosHeaders } from 'axios'
import { describe, expect, it } from 'vitest'
import { compressPhoto, MAX_PHOTO_BYTES } from './driverMedia'
import { formDataToFields, isOfflineError } from './offlineQueue'

describe('offline queue helpers', () => {
  it('keeps text fields and files when serialising a stop form', () => {
    const form = new FormData()
    form.append('results', '[{"job_id":1,"result":"DELIVERED"}]')
    form.append('signature', new Blob(['png'], { type: 'image/png' }), 'signature.png')

    const fields = formDataToFields(form)

    expect(fields[0]).toEqual(['results', '[{"job_id":1,"result":"DELIVERED"}]'])
    expect(fields[1][0]).toBe('signature')
    expect(fields[1][1]).toBeInstanceOf(Blob)
    expect(fields[1][2]).toBe('signature.png')
  })

  it('treats "no response" as offline but a server rejection as a real error', () => {
    const noSignal = new AxiosError('Network Error', 'ERR_NETWORK')
    const rejected = new AxiosError('Unprocessable', 'ERR_BAD_REQUEST', undefined, undefined, {
      status: 422, statusText: 'Unprocessable', data: {}, headers: {}, config: { headers: new AxiosHeaders() },
    })

    expect(isOfflineError(noSignal)).toBe(true)
    expect(isOfflineError(rejected)).toBe(false)
  })
})

describe('photo compression', () => {
  it('leaves photos that are already small enough untouched', async () => {
    const small = new File([new Uint8Array(1024)], 'small.jpg', { type: 'image/jpeg' })
    expect(await compressPhoto(small)).toBe(small)
    expect(MAX_PHOTO_BYTES).toBe(300 * 1024)
  })
})
