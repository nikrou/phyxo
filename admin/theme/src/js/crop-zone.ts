/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

export type Size = { width: number; height: number }
export type Rect = { x: number; y: number; w: number; h: number }
export type Edges = { l: number; t: number; r: number; b: number }

export function edgesToRect(edges: Edges, { width, height }: Size): Rect {
  return {
    x: edges.l * width,
    y: edges.t * height,
    w: (edges.r - edges.l) * width,
    h: (edges.b - edges.t) * height,
  }
}

export function rectToEdges(rect: Rect, { width, height }: Size): Edges {
  return {
    l: rect.x / width,
    t: rect.y / height,
    r: (rect.x + rect.w) / width,
    b: (rect.y + rect.h) / height,
  }
}

export type Sizing = {
  idealSize: [number, number]
  minSize: [number, number]
  maxCrop: number
}

// the center of interest is saved as one letter (a to z) per edge
const SAVED_STEPS = 25

/**
 * Same result as SizingParams::compute() and ImageRect, in PHP: tests/fixtures/crop-cases.json checks both.
 */
export function croppedRect(
  { width, height }: Size,
  { idealSize, minSize, maxCrop }: Sizing,
  edges: Edges | null
): Rect {
  const widthRatio = width / idealSize[0]
  const heightRatio = height / idealSize[1]
  const rect = { x: 0, y: 0, w: width, h: height }
  if (widthRatio <= 1 && heightRatio <= 1) {
    return rect
  }

  if (widthRatio > heightRatio) {
    if (height / widthRatio < minSize[1]) {
      const kept = Math.floor((height * idealSize[0]) / minSize[1])
      const pixels = Math.min(width - kept, Math.round(maxCrop * width))
      rect.x = cropBefore(width, pixels, edges && [edges.l, edges.r])
      rect.w = width - pixels
    }
  } else if (width / heightRatio < minSize[0]) {
    const kept = Math.floor((width * idealSize[1]) / minSize[0])
    const pixels = Math.min(height - kept, Math.round(maxCrop * height))
    rect.y = cropBefore(height, pixels, edges && [edges.t, edges.b])
    rect.h = height - pixels
  }

  return rect
}

function cropBefore(
  length: number,
  pixels: number,
  zone: [number, number] | null
): number {
  if (zone === null) {
    return Math.floor(pixels / 2)
  }

  const [start, end] = zone.map(
    (edge) => Math.round(edge * SAVED_STEPS) / SAVED_STEPS
  ) as [number, number]
  const center = (length * (start + end)) / 2

  return Math.max(
    0,
    Math.min(pixels, Math.round(center - (length - pixels) / 2))
  )
}
