/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import plupload from 'plupload'
import { sprintf } from 'sprintf-js'

import { initAddAlbum } from './add_album'
import { AlbumsApi } from './albums-api'
import { adminApiClient } from './api-client'
import { albumsCache } from './collection-cache'
import { fieldValue, find, setVisible } from './dom'
import { message } from './page-config'
import { enhanceAlbumSelects, findSelects } from './selects'
import {
  formatSize,
  parseUploadedImage,
  type UploadedImage,
  uploadErrorMessage,
  uploadFields,
  uploadSettings,
} from './upload-api'

interface UploadFile {
  id: string
  name: string
  size: number | undefined
  percent: number
  status: number
}

const STATUS_CLASSES: Record<number, string> = {
  [plupload.QUEUED]: 'plupload_delete',
  [plupload.UPLOADING]: 'plupload_uploading',
  [plupload.FAILED]: 'plupload_failed',
  [plupload.DONE]: 'plupload_done',
}

function createElement<K extends keyof HTMLElementTagNameMap>(
  tag: K,
  className: string,
  text = ''
): HTMLElementTagNameMap[K] {
  const element = document.createElement(tag)
  element.className = className
  element.textContent = text

  return element
}

function fileRow(file: UploadFile, onRemove: () => void): HTMLLIElement {
  const row = createElement('li', STATUS_CLASSES[file.status] ?? '')
  row.id = file.id

  const action = createElement('div', 'plupload_file_action')
  const removeLink = createElement('a', '')
  removeLink.href = '#'
  removeLink.style.display = 'block'
  removeLink.addEventListener('click', (event) => {
    event.preventDefault()
    if (file.status === plupload.QUEUED) {
      onRemove()
    }
  })
  action.append(removeLink)

  row.append(
    createElement('div', 'plupload_file_name', file.name),
    action,
    createElement('div', 'plupload_file_status', `${file.percent}%`),
    createElement('div', 'plupload_file_size', fileSize(file.size)),
    createElement('div', 'plupload_clearer')
  )

  return row
}

function fileSize(size: number | undefined): string {
  return formatSize(size, message)
}

function showFileStatus(file: UploadFile, error?: string): void {
  const row = document.getElementById(file.id)
  if (row === null) {
    return
  }

  row.className = STATUS_CLASSES[file.status] ?? ''
  find('.plupload_file_status', row)!.textContent = `${file.percent}%`
  if (error !== undefined) {
    row.className = 'plupload_failed'
    find('a', row)!.title = error
  }
}

function showTotalProgress(
  root: HTMLElement,
  uploader: plupload.Uploader
): void {
  const { percent, size } = uploader.total
  find('.plupload_progress_bar', root)!.style.width = `${percent}%`
  find('.plupload_total_status', root)!.textContent = `${percent}%`
  find('.plupload_total_file_size', root)!.textContent = fileSize(size)
}

function uploadedPhoto(image: UploadedImage): HTMLAnchorElement {
  const link = document.createElement('a')
  link.href = message('u_edit_pattern').replace('0', String(image.id))
  const thumbnail = createElement('img', 'thumbnail')
  thumbnail.src = image.thumbnailUrl ?? ''
  thumbnail.alt = ''
  thumbnail.title = image.name
  link.append(thumbnail)

  return link
}

function listItem(...content: (string | Node)[]): HTMLLIElement {
  const item = document.createElement('li')
  item.append(...content)

  return item
}

export function initPhotosUpload(): void {
  const { uploader_id: uploaderId, categoriesCache: albumsState } =
    window.phyxo ?? {}
  const root = uploaderId === undefined ? null : find(`#${uploaderId}`)
  if (albumsState !== undefined && find('#uploadForm') !== null) {
    const cache = albumsCache(albumsState)
    enhanceAlbumSelects(findSelects('categories'), cache)
    initAddAlbum(cache)
  }

  const fileList = find('#uploader_filelist')
  const startButton = find<HTMLButtonElement>('#startUpload')
  const levelSelect = find<HTMLSelectElement>('select[name="level"]')
  if (
    root === null ||
    fileList === null ||
    startButton === null ||
    levelSelect === null
  ) {
    return
  }

  const apiClient = adminApiClient()
  const { url, headers } = uploadSettings(apiClient)
  const uploadedIds: number[] = []
  let albumId: number | null = null

  const uploader = new plupload.Uploader({
    browse_button: 'addFiles',
    container: root,
    drop_element: root.id,
    runtimes: 'html5',
    url,
    headers,
    chunk_size: '500kb',
    filters: {
      max_file_size: '1000mb',
      mime_types: [{ title: 'Image files', extensions: message('file_exts') }],
    },
  })

  const showSummary = async () => {
    const summary = document.createElement('ul')
    summary.append(
      listItem(sprintf(message('photosUploaded_label'), uploadedIds.length))
    )
    find('.infos')?.replaceChildren(summary)
    if (albumId === null || uploadedIds.length === 0) {
      return
    }

    try {
      const album = await new AlbumsApi(apiClient).get(albumId)
      const link = document.createElement('a')
      link.href = message('u_album_pattern').replace('0', String(album.id))
      link.textContent = album.fullName
      const [before = '', after = ''] = sprintf(
        message('albumSummary_label'),
        '\n',
        album.imageCount
      ).split('\n')
      summary.append(listItem(before, link, after))
    } catch {
      // the number of uploaded photos is enough
    }
  }

  const finish = () => {
    showSummary()

    find<HTMLInputElement>('#batch_photos')!.value = uploadedIds.join(',')
    find<HTMLInputElement>('.afterUploadActions input[type="submit"]')!.value =
      sprintf(message('batch_label'), uploadedIds.length)

    setVisible('.hide-after-upload, #uploadingActions', false)
    setVisible('.show-after-upload', true)
  }

  uploader.bind('Init', () => {
    setVisible('.hide-before-upload', false)
    setVisible('#uploadingError, #uploadedPhotos, #uploadingActions', false)
    startButton.disabled = true
  })

  uploader.bind('FilesAdded', (up: plupload.Uploader, files: UploadFile[]) => {
    find('.plupload_droptext', fileList)?.remove()
    files.forEach((file) =>
      fileList.append(
        fileRow(file, () => {
          up.removeFile(file)
          document.getElementById(file.id)?.remove()
        })
      )
    )
  })

  uploader.bind('QueueChanged', (up: plupload.Uploader) => {
    startButton.disabled = up.files.length === 0
    // plupload updates the totals after this event
    queueMicrotask(() => showTotalProgress(root, up))
  })

  uploader.bind('BeforeUpload', (up: plupload.Uploader, file: UploadFile) => {
    setVisible('#startUpload, #addFiles', false)
    setVisible('#uploadedPhotos, #uploadingActions', true)

    levelSelect.disabled = true
    albumId = parseInt(fieldValue('category'), 10)
    up.setOption(
      'multipart_params',
      uploadFields(albumId, parseInt(levelSelect.value, 10), file.name, file.id)
    )
  })

  // plupload always sends the file name as "name", which the API takes as the title of the image:
  // the file name goes in "fileName" (uploadFields)
  uploader.bind(
    'BeforeChunkUpload',
    (
      _up: plupload.Uploader,
      _file: UploadFile,
      args: Record<string, unknown>
    ) => {
      delete args.name
    }
  )

  uploader.bind('UploadProgress', (up: plupload.Uploader, file: UploadFile) => {
    showFileStatus(file)
    showTotalProgress(root, up)
  })

  uploader.bind(
    'FileUploaded',
    (
      _up: plupload.Uploader,
      file: UploadFile,
      { response }: { response: string }
    ) => {
      showFileStatus(file)

      const image = parseUploadedImage(response)
      uploadedIds.push(image.id)
      find('#uploadedPhotos .photos')?.prepend(uploadedPhoto(image))
    }
  )

  uploader.bind('StateChanged', (up: plupload.Uploader) => {
    if (up.state === plupload.STARTED) {
      up.disableBrowse(true)
    }
  })

  uploader.bind('UploadComplete', finish)

  uploader.bind('Error', (_up: plupload.Uploader, error: plupload_error) => {
    const details = [
      uploadErrorMessage(error.response) ?? error.message,
      error.code === plupload.FILE_SIZE_ERROR ? message('file_too_large') : '',
      error.code === plupload.FILE_EXTENSION_ERROR
        ? message('invalid_file_extension')
        : '',
      error.file?.name ?? '',
    ].filter((part) => part !== '')
    const text = details.join(' ')

    if (error.file !== undefined) {
      showFileStatus(error.file, text)
    }
    setVisible('#uploadingError', true)
    find('#uploadingError .messages')?.append(createElement('p', '', text))
  })

  startButton.addEventListener('click', (event) => {
    event.preventDefault()
    uploader.start()
  })
  find('#cancelUpload')?.addEventListener('click', (event) => {
    event.preventDefault()
    uploader.stop()
    finish()
  })

  uploader.init()
}
