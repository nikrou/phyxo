import jcrop from 'jcrop'
import { croppedRect, edgesToRect, rectToEdges } from './crop-zone'

// with multi: false, Jcrop never allows to remove the only zone
const SINGLE_REMOVABLE_ZONE = { multi: true, multiMin: 0, multiMax: 1 }

function drawPreviews(img, edges) {
  document.querySelectorAll('canvas.crop-preview').forEach((canvas) => {
    const sizing = JSON.parse(canvas.dataset.sizing)
    const photo = { width: img.naturalWidth, height: img.naturalHeight }
    const { x, y, w, h } = croppedRect(photo, sizing, edges)
    const scale = Math.max(w / sizing.idealSize[0], h / sizing.idealSize[1], 1)
    canvas.width = Math.floor(w / scale)
    canvas.height = Math.floor(h / scale)
    canvas
      .getContext('2d')
      .drawImage(img, x, y, w, h, 0, 0, canvas.width, canvas.height)
  })
}

function initCenterOfInterest(img) {
  const stage = jcrop.attach(img, SINGLE_REMOVABLE_ZONE)

  drawPreviews(img, phyxo.coi ?? null)

  stage.listen('crop.update', (widget) => {
    drawPreviews(img, rectToEdges(widget.pos, img))
  })

  stage.listen('crop.change', (widget) => {
    if (widget.pos.w < 1 || widget.pos.h < 1) {
      stage.removeWidget(widget)
      return
    }

    const edges = rectToEdges(widget.pos, img)
    Object.keys(edges).forEach((edge) => $(`#${edge}`).val(edges[edge]))
  })

  stage.listen('crop.remove', () => {
    $('#l,#t,#r,#b').val('')
    drawPreviews(img, null)
  })

  if (phyxo.coi !== undefined) {
    const { x, y, w, h } = edgesToRect(phyxo.coi, img)
    stage.newWidget(jcrop.Rect.create(x, y, w, h))
  }
}

$(function () {
  const img = document.getElementById('jcrop')
  if (img === null) {
    return
  }

  if (img.complete) {
    initCenterOfInterest(img)
  } else {
    img.addEventListener('load', () => initCenterOfInterest(img), {
      once: true,
    })
  }
})
