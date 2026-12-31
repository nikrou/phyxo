/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { albumsCache } from './collection-cache'
import {
  albumChoices,
  enhanceAlbumSelects,
  findSelects,
  NO_ALBUM,
} from './selects'

export function initAlbumProperties(): void {
  const { categoriesCache: state, cat_id: currentAlbum } = window.phyxo ?? {}
  if (state === undefined || currentAlbum === undefined) {
    return
  }

  // an album cannot move into itself or into one of its sub-albums
  const albumId = parseInt(currentAlbum, 10)
  enhanceAlbumSelects(
    findSelects('parent-categories'),
    albumsCache(state),
    (albums) => [
      NO_ALBUM,
      ...albumChoices(
        albums.filter(
          ({ id, ancestorIds }) =>
            id !== albumId && !(ancestorIds ?? []).includes(albumId)
        )
      ),
    ]
  )
}
