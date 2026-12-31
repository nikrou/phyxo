/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import '../scss/style.scss'
import 'bootstrap'

import { initAlbumPermissions } from './album-permissions'
import { initAlbumProperties } from './album-properties'
import { initBatchManager } from './batch_manager_global'
import { initAlbumsOrder } from './cat-list'
import { initComments } from './comments'
import { initConfiguration } from './configuration'
import { find, onReady } from './dom'
import { initPhotosOrder } from './element_set_ranks'
import { initExtensionDetails } from './extensions'
import { initGroups } from './groups-list'
import { initImagePreviews } from './image-preview'
import { initMenubarOrder } from './menubar'
import { initNavigation } from './navigation'
import { initPhotoProperties } from './photo-properties'
import { initRatesDeletion } from './rates'
import { enhanceTagSelects } from './selects'
import { initTags } from './tags'
import { initUnsavedChanges } from './unsaved-changes'

;[
  initNavigation,
  initUnsavedChanges,
  initImagePreviews,
  enhanceTagSelects,
  initAlbumPermissions,
  initAlbumProperties,
  initAlbumsOrder,
  initBatchManager,
  initComments,
  initConfiguration,
  initExtensionDetails,
  initGroups,
  initMenubarOrder,
  initPhotoProperties,
  initPhotosOrder,
  initRatesDeletion,
  initTags,
].forEach(onReady)

// pages that need large libraries
const pages: Record<string, () => Promise<() => void>> = {
  '#jcrop': async () => (await import('./photo-coi')).initCenterOfInterest,
  '#uploadForm': async () =>
    (await import('./photos_add_direct')).initPhotosUpload,
  '#plugins-list': async () => (await import('./plugins-list')).initPluginsList,
  '#users-list': async () => (await import('./users-list')).initUsersList,
}

onReady(async () => {
  for (const [selector, load] of Object.entries(pages)) {
    if (find(selector) !== null) {
      const init = await load()
      init()
    }
  }
})
