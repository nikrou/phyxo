/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import type { ApiClient } from './api-client'

export interface RatesSelection {
  imageId?: number
  anonymousId?: string
}

/**
 * Removes rates of a user, all of them or only those of a guest or on an image.
 */
export function deleteUserRates(
  client: ApiClient,
  userId: number,
  { imageId, anonymousId }: RatesSelection = {}
): Promise<null> {
  const query = new URLSearchParams()
  if (imageId !== undefined) {
    query.set('image', String(imageId))
  }

  if (anonymousId !== undefined && anonymousId !== '') {
    query.set('anonymousId', anonymousId)
  }

  const search = query.toString()

  return client.request<null>(
    'DELETE',
    `/admin/users/${userId}/rates${search === '' ? '' : `?${search}`}`
  )
}
