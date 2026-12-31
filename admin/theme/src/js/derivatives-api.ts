/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import type { ApiClient, Collection } from './api-client'

interface MissingDerivative {
  imageId: number
  type: string
  url: string
}

export const MAX_IMAGES_PER_REQUEST = 500

/**
 * Urls of the sizes not generated yet: requesting each one generates its file.
 */
export async function missingDerivativeUrls(
  client: ApiClient,
  imageIds: number[],
  types: string[]
): Promise<string[]> {
  if (imageIds.length === 0) {
    return []
  }

  const query = new URLSearchParams({
    images: imageIds.slice(0, MAX_IMAGES_PER_REQUEST).join(','),
  })
  if (types.length > 0) {
    query.set('types', types.join(','))
  }

  // not paginated: at most one entry per size of each image
  const derivatives = await client.request<Collection<MissingDerivative>>(
    'GET',
    `/admin/missing-derivatives?${query.toString()}`
  )

  return (derivatives.member ?? []).map((derivative) => derivative.url)
}

export interface GenerationProgress {
  total: number
  succeeded: number
  failed: number
}

/**
 * Generates the missing sizes one after the other: each request makes the server work.
 */
export async function generateMissingDerivatives(
  client: ApiClient,
  imageIds: number[],
  types: string[],
  generate: (url: string) => Promise<boolean>,
  onProgress: (progress: GenerationProgress) => void
): Promise<GenerationProgress> {
  const progress = { total: 0, succeeded: 0, failed: 0 }

  for (
    let start = 0;
    start < imageIds.length;
    start += MAX_IMAGES_PER_REQUEST
  ) {
    const urls = await missingDerivativeUrls(
      client,
      imageIds.slice(start, start + MAX_IMAGES_PER_REQUEST),
      types
    )
    progress.total += urls.length
    onProgress({ ...progress })

    for (const url of urls) {
      if (await generate(url)) {
        progress.succeeded++
      } else {
        progress.failed++
      }
      onProgress({ ...progress })
    }
  }

  return progress
}
