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

export interface AdminTag {
  id: number
  name: string
}

export interface CachedTag {
  // forms send an existing tag as ~~id~~ and a new one by its name
  id: string
  name: string
}

export function toCachedTags(tags: AdminTag[]): CachedTag[] {
  return tags.map((tag) => ({ id: `~~${tag.id}~~`, name: tag.name }))
}

export class TagsApi {
  constructor(private readonly client: ApiClient) {}

  async listForCache(): Promise<CachedTag[]> {
    return toCachedTags(await this.client.fetchAll<AdminTag>('/admin/tags'))
  }
}
