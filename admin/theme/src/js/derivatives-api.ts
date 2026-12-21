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
