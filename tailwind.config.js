import defaultTheme from 'tailwindcss/defaultTheme'
import forms from '@tailwindcss/forms'
import typography from '@tailwindcss/typography'

export default {
  darkMode: 'class',
  content: [
    './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
    './vendor/laravel/jetstream/**/*.blade.php',
    './storage/framework/views/*.php',
    './resources/views/**/*.blade.php',
    './resources/js/**/*.{vue,js,ts}'
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Inter', ...defaultTheme.fontFamily.sans],
        mono: ['JetBrains Mono', 'ui-monospace', 'SFMono-Regular', 'Menlo', 'Monaco', 'Consolas', 'monospace']
      },
      zIndex: {
        sidebar: 'var(--z-sidebar, 20)',
        'drawer-backdrop': 'var(--z-drawer-backdrop, 30)',
        drawer: 'var(--z-drawer, 40)',
        'resize-shield': 'var(--z-resize-shield, 45)',
        popover: 'var(--z-popover, 50)',
        toast: 'var(--z-toast, 55)',
        notification: 'var(--z-notification, 60)'
      },
      borderRadius: {
        sm: 'var(--border-radius-sm, 0.125rem)',
        DEFAULT: 'var(--border-radius-default, 0.25rem)',
        md: 'var(--border-radius-md, 0.375rem)',
        lg: 'var(--border-radius-lg, 0.5rem)',
        xl: 'var(--border-radius-xl, 0.75rem)',
        '2xl': 'var(--border-radius-2xl, 1rem)',
        '3xl': 'var(--border-radius-3xl, 1.5rem)'
      },
      boxShadow: {
        sm: 'var(--shadow-sm, 0 1px 2px 0 rgb(0 0 0 / 0.05))',
        DEFAULT: 'var(--shadow-default, 0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1))',
        md: 'var(--shadow-md, 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1))',
        lg: 'var(--shadow-lg, 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1))',
        xl: 'var(--shadow-xl, 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1))',
        '2xl': 'var(--shadow-2xl, 0 25px 50px -12px rgb(0 0 0 / 0.25))'
      },
      colors: {
        brand: {
          50: 'rgb(var(--color-brand-50-rgb, 238 242 255) / <alpha-value>)',
          100: 'rgb(var(--color-brand-100-rgb, 224 231 255) / <alpha-value>)',
          200: 'rgb(var(--color-brand-200-rgb, 199 210 254) / <alpha-value>)',
          300: 'rgb(var(--color-brand-300-rgb, 165 180 252) / <alpha-value>)',
          400: 'rgb(var(--color-brand-400-rgb, 129 140 248) / <alpha-value>)',
          500: 'rgb(var(--color-brand-500-rgb, 99 102 241) / <alpha-value>)',
          600: 'rgb(var(--color-brand-600-rgb, 79 70 229) / <alpha-value>)',
          700: 'rgb(var(--color-brand-700-rgb, 67 56 202) / <alpha-value>)',
          800: 'rgb(var(--color-brand-800-rgb, 55 48 163) / <alpha-value>)',
          900: 'rgb(var(--color-brand-900-rgb, 49 46 129) / <alpha-value>)',
          950: 'rgb(var(--color-brand-950-rgb, 30 27 75) / <alpha-value>)'
        },
        dark: {
          base: 'rgb(var(--color-bg-base) / <alpha-value>)',
          surface: 'rgb(var(--color-bg-surface) / <alpha-value>)',
          elevated: 'rgb(var(--color-bg-elevated) / <alpha-value>)',
          border: 'rgb(var(--color-border) / <alpha-value>)'
        },
        divider: 'rgb(var(--color-divider) / <alpha-value>)',
        'on-brand': 'rgb(var(--color-on-brand, 255 255 255) / <alpha-value>)',
        'on-success': 'rgb(var(--color-on-success, 2 6 23) / <alpha-value>)',
        'on-warning': 'rgb(var(--color-on-warning, 2 6 23) / <alpha-value>)',
        'on-danger': 'rgb(var(--color-on-danger, 255 255 255) / <alpha-value>)',
        'on-info': 'rgb(var(--color-on-info, 2 6 23) / <alpha-value>)',
        'overlay-backdrop': 'rgb(var(--color-overlay-backdrop, 2 6 23) / <alpha-value>)',
        success: {
          DEFAULT: 'rgb(var(--color-success) / <alpha-value>)',
          fg: 'rgb(var(--color-success-fg) / <alpha-value>)',
          bg: 'rgb(var(--color-success-bg) / <alpha-value>)',
          border: 'rgb(var(--color-success-border) / <alpha-value>)'
        },
        warning: {
          DEFAULT: 'rgb(var(--color-warning) / <alpha-value>)',
          fg: 'rgb(var(--color-warning-fg) / <alpha-value>)',
          bg: 'rgb(var(--color-warning-bg) / <alpha-value>)',
          border: 'rgb(var(--color-warning-border) / <alpha-value>)'
        },
        danger: {
          DEFAULT: 'rgb(var(--color-danger) / <alpha-value>)',
          fg: 'rgb(var(--color-danger-fg) / <alpha-value>)',
          bg: 'rgb(var(--color-danger-bg) / <alpha-value>)',
          border: 'rgb(var(--color-danger-border) / <alpha-value>)'
        },
        info: {
          DEFAULT: 'rgb(var(--color-info) / <alpha-value>)',
          fg: 'rgb(var(--color-info-fg) / <alpha-value>)',
          bg: 'rgb(var(--color-info-bg) / <alpha-value>)',
          border: 'rgb(var(--color-info-border) / <alpha-value>)'
        },
        slate: {
          50: 'rgb(var(--color-text-50) / <alpha-value>)',
          100: 'rgb(var(--color-text-100) / <alpha-value>)',
          200: 'rgb(var(--color-text-200) / <alpha-value>)',
          300: 'rgb(var(--color-text-300) / <alpha-value>)',
          400: 'rgb(var(--color-text-400) / <alpha-value>)',
          500: 'rgb(var(--color-text-500) / <alpha-value>)',
          600: 'rgb(var(--color-text-600) / <alpha-value>)',
          700: 'rgb(var(--color-text-700) / <alpha-value>)',
          800: 'rgb(var(--color-text-800) / <alpha-value>)',
          900: 'rgb(var(--color-text-900) / <alpha-value>)',
          950: 'rgb(var(--color-text-950) / <alpha-value>)'
        }
      },
      backgroundImage: {
        'gradient-radial': 'radial-gradient(var(--tw-gradient-stops))',
        'glass-gradient': 'linear-gradient(135deg, rgba(255, 255, 255, 0.05) 0%, rgba(255, 255, 255, 0.01) 100%)'
      },
      animation: {
        'fade-in': 'fadeIn 0.25s ease-out',
        'slide-up': 'slideUp 0.35s cubic-bezier(0.16, 1, 0.3, 1)'
      },
      keyframes: {
        fadeIn: {
          '0%': { opacity: '0' },
          '100%': { opacity: '1' }
        },
        slideUp: {
          '0%': { transform: 'translateY(10px)', opacity: '0' },
          '100%': { transform: 'translateY(0)', opacity: '1' }
        }
      }
    }
  },
  plugins: [forms, typography]
}
