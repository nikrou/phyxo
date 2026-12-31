/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { describe, expect, it, vi } from 'vitest'

import type { ApiClient } from './api-client'
import {
  generateMissingDerivatives,
  MAX_IMAGES_PER_REQUEST,
} from './derivatives-api'

function clientWith(...answers: string[][]) {
  const request = vi.fn(async (_method: string, _path: string) => ({
    member: (answers.shift() ?? []).map((url) => ({ url })),
  }))

  return { client: { request } as unknown as ApiClient, request }
}

describe('generateMissingDerivatives', () => {
  it('counts the generated and failed files', async () => {
    const { client } = clientWith(['/a', '/b', '/c'])
    const onProgress = vi.fn()

    const result = await generateMissingDerivatives(
      client,
      [1, 2],
      ['thumb'],
      async (url) => url !== '/b',
      onProgress
    )

    expect(result).toEqual({ total: 3, succeeded: 2, failed: 1 })
    expect(onProgress).toHaveBeenLastCalledWith(result)
  })

  it('splits a large selection into several requests', async () => {
    const { client, request } = clientWith(['/a'], ['/b'])
    const ids = Array.from(
      { length: MAX_IMAGES_PER_REQUEST + 1 },
      (_, index) => index + 1
    )

    const result = await generateMissingDerivatives(
      client,
      ids,
      [],
      async () => true,
      () => {}
    )

    expect(request).toHaveBeenCalledTimes(2)
    expect(request.mock.calls[1]?.[1]).toContain(
      `images=${MAX_IMAGES_PER_REQUEST + 1}`
    )
    expect(result.succeeded).toBe(2)
  })
})
