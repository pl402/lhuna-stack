import { reactive } from 'vue'

const state = reactive({
  toasts: []
})

let nextId = 1

export function dismissToast(id) {
  const idx = state.toasts.findIndex((t) => t.id === id)
  if (idx !== -1) {
    state.toasts.splice(idx, 1)
  }
}

export function notify(payload = {}, duration = 3500) {
  const id = nextId++
  const group = payload.group || 'main'
  const item = {
    id,
    group,
    title: payload.title || '',
    text: payload.text || ''
  }

  state.toasts.push(item)

  if (duration > 0 && typeof window !== 'undefined') {
    window.setTimeout(() => {
      dismissToast(id)
    }, duration)
  }

  return id
}

export function useToast() {
  return {
    toasts: state.toasts,
    notify,
    dismiss: dismissToast
  }
}
