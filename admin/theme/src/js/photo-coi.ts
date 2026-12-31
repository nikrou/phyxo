/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import jcrop from 'jcrop'
import {
  croppedRect,
  type Edges,
  edgesToRect,
  rectToEdges,
  type Sizing,
} from './crop-zone'
import { find, findAll } from './dom'

// with multi: false, Jcrop never allows to remove the only zone
const SINGLE_REMOVABLE_ZONE = { multi: true, multiMin: 0, multiMax: 1 }

function drawPreviews(img: HTMLImageElement, edges: Edges | null): void {
  findAll<HTMLCanvasElement>('canvas.crop-preview').forEach((canvas) => {
    const sizing = JSON.parse(canvas.dataset.sizing ?? '') as Sizing
    const photo = { width: img.naturalWidth, height: img.naturalHeight }
    const { x, y, w, h } = croppedRect(photo, sizing, edges)
    const scale = Math.max(w / sizing.idealSize[0], h / sizing.idealSize[1], 1)
    canvas.width = Math.floor(w / scale)
    canvas.height = Math.floor(h / scale)
    canvas
      .getContext('2d')
      ?.drawImage(img, x, y, w, h, 0, 0, canvas.width, canvas.height)
  })
}

function setEdgeFields(edges: Edges | null): void {
  ;(['l', 't', 'r', 'b'] as const).forEach((edge) => {
    const field = find<HTMLInputElement>(`#${edge}`)
    if (field !== null) {
      field.value = edges === null ? '' : String(edges[edge])
    }
  })
}

function attachZone(img: HTMLImageElement): void {
  const coi = window.phyxo?.coi
  const stage = jcrop.attach(img, SINGLE_REMOVABLE_ZONE)

  drawPreviews(img, coi ?? null)

  stage.listen('crop.update', (widget) => {
    drawPreviews(img, rectToEdges(widget.pos, img))
  })

  stage.listen('crop.change', (widget) => {
    if (widget.pos.w < 1 || widget.pos.h < 1) {
      stage.removeWidget(widget)
      return
    }

    setEdgeFields(rectToEdges(widget.pos, img))
  })

  stage.listen('crop.remove', () => {
    setEdgeFields(null)
    drawPreviews(img, null)
  })

  if (coi !== undefined) {
    const { x, y, w, h } = edgesToRect(coi, img)
    stage.newWidget(jcrop.Rect.create(x, y, w, h))
  }
}

export function initCenterOfInterest(): void {
  const img = find<HTMLImageElement>('#jcrop')
  if (img === null) {
    return
  }

  if (img.complete) {
    attachZone(img)
  } else {
    img.addEventListener('load', () => attachZone(img), { once: true })
  }
}
