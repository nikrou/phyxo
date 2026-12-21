/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import { addImagesToCaddie } from './caddie'

describe('addImagesToCaddie', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('posts the image ids as JSON with the session cookie and the Phyxo header', async () => {
    const fetch = vi.fn().mockResolvedValue(new Response(null, { status: 204 }))
    vi.stubGlobal('fetch', fetch)

    await addImagesToCaddie('/phyxo/', [12, 34])

    expect(fetch).toHaveBeenCalledTimes(1)
    const [url, options] = fetch.mock.calls[0]
    expect(url).toBe('/phyxo/api/admin/caddie/images')
    expect(options.method).toBe('POST')
    expect(options.credentials).toBe('same-origin')
    expect(options.headers['Content-Type']).toBe('application/json')
    expect(options.headers['X-Requested-With']).toBe('phyxo')
    expect(JSON.parse(options.body)).toEqual({ imageIds: [12, 34] })
  })

  it('fails with the HTTP status when the API refuses', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(null, { status: 403, statusText: 'Forbidden' })))

    await expect(addImagesToCaddie('/', [1])).rejects.toThrow('403 Forbidden')
  })
})
