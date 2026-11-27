function updateScrollShadow(el) {
  if (!el || !el.classList?.contains('custom-scrollbar')) return
  const hasOverflowY = el.scrollHeight > el.clientHeight + 4
  const top = hasOverflowY && el.scrollTop > 4
  const bottom = hasOverflowY && el.scrollTop + el.clientHeight < el.scrollHeight - 4
  el.dataset.scrollTop = top ? 'true' : 'false'
  el.dataset.scrollBottom = bottom ? 'true' : 'false'

  const hasOverflowX = el.scrollWidth > el.clientWidth + 4
  const left = hasOverflowX && el.scrollLeft > 4
  const right = hasOverflowX && el.scrollLeft + el.clientWidth < el.scrollWidth - 4
  el.dataset.scrollLeft = left ? 'true' : 'false'
  el.dataset.scrollRight = right ? 'true' : 'false'
}

function scheduleUpdate(el) {
  const state = el._scrollShadowState
  if (!state || state.rafId !== null) return
  state.rafId = requestAnimationFrame(() => {
    state.rafId = null
    updateScrollShadow(el)
  })
}

export const vScrollShadow = {
  mounted(el) {
    const onScroll = () => scheduleUpdate(el)
    let resizeObserver = null

    if (typeof ResizeObserver !== 'undefined') {
      resizeObserver = new ResizeObserver(() => scheduleUpdate(el))
      resizeObserver.observe(el)
    }

    el.addEventListener('scroll', onScroll, { passive: true })
    el._scrollShadowState = {
      rafId: null,
      onScroll,
      resizeObserver
    }
    scheduleUpdate(el)
  },
  updated(el) {
    scheduleUpdate(el)
  },
  unmounted(el) {
    const state = el._scrollShadowState
    if (!state) return
    if (state.rafId !== null) {
      cancelAnimationFrame(state.rafId)
    }
    el.removeEventListener('scroll', state.onScroll)
    state.resizeObserver?.disconnect()
    delete el._scrollShadowState
  }
}
