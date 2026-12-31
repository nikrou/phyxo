declare module 'jcrop' {
  interface CropRect {
    x: number
    y: number
    w: number
    h: number
  }

  interface Widget {
    pos: CropRect
  }

  interface Stage {
    listen(
      event: 'crop.update' | 'crop.change' | 'crop.remove',
      callback: (widget: Widget) => void
    ): void
    newWidget(rect: CropRect): Widget
    removeWidget(widget: Widget): void
  }

  const jcrop: {
    attach(
      image: HTMLImageElement,
      options: { multi: boolean; multiMin: number; multiMax: number }
    ): Stage
    Rect: { create(x: number, y: number, w: number, h: number): CropRect }
  }

  export default jcrop
}
