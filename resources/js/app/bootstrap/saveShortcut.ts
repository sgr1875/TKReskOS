// Alt+S clicks the Save button and Alt+A clicks the Add button of the active form.
// When a dialog or overlay is open, its button wins; otherwise the first visible,
// enabled button with a matching label on the page.
const SHORTCUTS: Record<string, { code: string; label: RegExp }> = {
  save: { code: 'KeyS', label: /^\s*save\b/i },
  add: { code: 'KeyA', label: /^\s*add\b/i },
}

function isUsable(el: HTMLButtonElement): boolean {
  if (el.disabled || el.getAttribute('aria-disabled') === 'true') return false

  return el.getClientRects().length > 0
}

function findButton(label: RegExp): HTMLButtonElement | null {
  const overlays = Array.from(document.querySelectorAll<HTMLElement>('.v-overlay--active .v-overlay__content'))
  const scopes: ParentNode[] = [...overlays.reverse(), document]

  for (const scope of scopes) {
    const match = Array.from(scope.querySelectorAll<HTMLButtonElement>('button.v-btn'))
      .find((btn) => label.test(btn.textContent ?? '') && isUsable(btn))
    if (match) return match
  }

  return null
}

export function installSaveShortcut(): () => void {
  const onKeydown = (event: KeyboardEvent) => {
    if (!event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return

    const shortcut = Object.values(SHORTCUTS).find((s) => s.code === event.code)
    if (!shortcut) return

    const button = findButton(shortcut.label)
    if (!button) return

    event.preventDefault()
    button.click()
  }

  window.addEventListener('keydown', onKeydown)

  return () => window.removeEventListener('keydown', onKeydown)
}
