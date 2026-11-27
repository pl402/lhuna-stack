import { nextTick, onMounted, watch } from 'vue'
import { closeTopLayer } from '@/utils/topLayerDialog.js'

function isOutsideDialog(event, el) {
  const rect = el.getBoundingClientRect()
  return (
    event.clientX < rect.left ||
    event.clientX > rect.right ||
    event.clientY < rect.top ||
    event.clientY > rect.bottom
  )
}

export function useTopLayerDialog(dialogRef, isOpenGetter, options = {}) {
  const {
    preventClose = () => false,
    onBeforeOpen,
    onOpen,
    onClose
  } = options

  let pressedOutside = false

  function requestClose() {
    if (preventClose()) return
    const el = dialogRef.value
    if (el && el.open) {
      closeTopLayer(el)
    } else {
      onClose?.()
    }
  }

  function onDialogClose() {
    onClose?.()
  }

  function onDialogCancel() {
    requestClose()
  }

  function onPointerDown(event) {
    if ('closedBy' in HTMLDialogElement.prototype) return
    const el = dialogRef.value
    if (!el || !el.open) return
    pressedOutside = isOutsideDialog(event, el)
  }

  function onPointerUp(event) {
    if ('closedBy' in HTMLDialogElement.prototype) return
    const el = dialogRef.value
    if (!el || !el.open) return
    if (pressedOutside && isOutsideDialog(event, el)) {
      requestClose()
    }
    pressedOutside = false
  }

  async function syncOpenState(isOpen) {
    await nextTick()
    const el = dialogRef.value
    if (!el) return
    if (isOpen) {
      el.removeAttribute('data-closing')
      onBeforeOpen?.()
      if (!el.open) {
        el.showModal()
      }
      await nextTick()
      onOpen?.()
    } else if (el.open) {
      closeTopLayer(el)
    }
  }

  watch(isOpenGetter, syncOpenState)

  onMounted(() => {
    if (isOpenGetter()) {
      syncOpenState(true)
    }
  })

  return {
    requestClose,
    onDialogClose,
    onDialogCancel,
    onPointerDown,
    onPointerUp
  }
}
