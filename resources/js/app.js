import './bootstrap'

import { createApp, h } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'
import LhunaIcon from '@/Components/lhuna/LhunaIcon.vue'
import { vScrollShadow } from '@/directives/vScrollShadow.js'
import { setThemeFromProps } from '@/themes/lhunaTheme.js'

const appName = window.document.getElementsByTagName('title')[0]?.innerText || 'Lhuna-Stack'

createInertiaApp({
  title: (title) => `${title} - ${appName}`,
  resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
  progress: {
    color: '#6366f1'
  },
  setup({ el, App, props, plugin }) {
    const app = createApp({ render: () => h(App, props) })
      .component('LhunaIcon', LhunaIcon)
      .component('font-awesome-icon', LhunaIcon)
      .directive('scroll-shadow', vScrollShadow)
      .use(plugin)
      .mixin({ methods: { route } })

    app.mixin({
      mounted() {
        if (this.$page && this.$page.props) {
          this.$watch(
            () => [
              this.$page.props.themeColor,
              this.$page.props.themeRadius,
              this.$page.props.themeShadow,
              this.$page.props.themeOrbs
            ],
            ([color, radius, shadow, orbs]) => {
              setThemeFromProps({ color, radius, shadow, orbs })
            },
            { immediate: true }
          )
        }
      }
    })

    return app.mount(el)
  }
})
