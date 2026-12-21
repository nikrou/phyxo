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

export interface AdminAlbum {
  id: number
  name: string
  parentId: number | null
  ancestorIds: number[]
  fullName: string
  imageCount: number
}

export interface CachedAlbum {
  id: number
  name: string
  fullname: string
  ancestorIds: number[]
  pos: number
}

export function toCachedAlbums(albums: AdminAlbum[]): CachedAlbum[] {
  return albums.map((album, pos) => ({
    id: album.id,
    name: album.name,
    fullname: album.fullName,
    ancestorIds: album.ancestorIds,
    pos,
  }))
}

export class AlbumsApi {
  constructor(private readonly client: ApiClient) {}

  // the API lists the albums in the gallery order
  async listForCache(): Promise<CachedAlbum[]> {
    return toCachedAlbums(
      await this.client.fetchAll<AdminAlbum>('/admin/albums')
    )
  }

  get(albumId: number): Promise<AdminAlbum> {
    return this.client.request<AdminAlbum>('GET', `/admin/albums/${albumId}`)
  }

  create(name: string, parentId: number | null): Promise<AdminAlbum> {
    return this.client.request<AdminAlbum>('POST', '/admin/albums', {
      name,
      parentId,
    })
  }
}
