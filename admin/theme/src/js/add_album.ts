/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { Modal } from 'bootstrap'

import { AlbumsApi, type CachedAlbum } from './albums-api'
import { adminApiClient } from './api-client'
import type { CollectionCache } from './collection-cache'
import { find, onClick, setVisible } from './dom'
import {
  albumChoices,
  enhanceAlbumSelects,
  insertChoice,
  NO_ALBUM,
  selectChoice,
} from './selects'

export function initAddAlbum(cache: CollectionCache<CachedAlbum>): void {
  const modalElement = find('#addAlbumForm')
  const form = find<HTMLFormElement>('#addAlbumForm form')
  const parentSelect = find<HTMLSelectElement>(
    '#addAlbumForm [name="category_parent"]'
  )
  const nameInput = find<HTMLInputElement>(
    '#addAlbumForm [name="category_name"]'
  )
  const error = find('#categoryNameError')
  if (
    modalElement === null ||
    form === null ||
    parentSelect === null ||
    nameInput === null ||
    error === null
  ) {
    return
  }

  const albumsApi = new AlbumsApi(adminApiClient())
  const modal = new Modal(modalElement)
  let targetSelect: HTMLSelectElement | null = null

  enhanceAlbumSelects([parentSelect], cache, (albums) => [
    NO_ALBUM,
    ...albumChoices(albums),
  ]).catch((reason: Error) => (error.textContent = reason.message))

  onClick('[data-add-album]', (button) => {
    targetSelect = find<HTMLSelectElement>(
      `select[name="${button.dataset.addAlbum}"]`
    )
    modal.show()
  })

  modalElement.addEventListener('shown.bs.modal', () => nameInput.focus())

  form.addEventListener('submit', async (event) => {
    event.preventDefault()
    error.textContent = ''
    setVisible('#albumCreationLoading', true)

    try {
      const parentId = parseInt(parentSelect.value, 10) || null
      const album = await albumsApi.create(nameInput.value, parentId)
      const choice = { id: album.id, label: album.fullName }

      if (targetSelect !== null) {
        insertChoice(
          targetSelect,
          choice,
          parentId === null ? null : String(parentId)
        )
        selectChoice(targetSelect, String(album.id))
      }
      insertChoice(parentSelect, choice, String(parentId ?? NO_ALBUM.id))
      selectChoice(parentSelect, String(NO_ALBUM.id))

      // the next page load fetches the albums again
      cache.clear()
      nameInput.value = ''
      modal.hide()
    } catch (reason) {
      error.textContent = reason instanceof Error ? reason.message : ''
    } finally {
      setVisible('#albumCreationLoading', false)
    }
  })
}
