(() => {
  if (window.ocnCallbackMounted) return
  window.ocnCallbackMounted = true
  function fieldError(field, message) {
    const hint = document.getElementById(field.getAttribute('aria-describedby'))
    if (hint) hint.textContent = message
    field.classList.toggle('is-invalid', !!message)
    field.setAttribute('aria-invalid', String(!!message))
  }
  document.addEventListener('input', event => {
    if (event.target.matches('[data-ocn-callback] [aria-invalid="true"]')) fieldError(event.target, '')
  })
  document.addEventListener('submit', async event => {
    const form = event.target
    if (!form.matches('[data-ocn-callback]') || event.defaultPrevented) return
    event.preventDefault()
    const button = form.querySelector('button')
    if (button.disabled) return
    const output = form.parentNode.querySelector('[data-ocn-callback-result]')
    output.textContent = ''
    output.classList.remove('is-invalid')
    button.disabled = true
    try {
      const response = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
      if (!response.ok) throw Error()
      const json = await response.json()
      if (json.success) {
        form.reset()
        form.hidden = true
        output.textContent = json.success
        output.focus()
      } else if (json.fields) {
        let first
        for (const key of ['telephone', 'agree']) {
          const field = form.elements.namedItem(key)
          fieldError(field, json.fields[key] || '')
          if (json.fields[key]) first ??= field
        }
        first?.focus()
      } else {
        output.classList.add('is-invalid')
        output.textContent = json.error || form.dataset.error
      }
    } catch {
      output.classList.add('is-invalid')
      output.textContent = form.dataset.error
    } finally {
      button.disabled = false
    }
  })
})()
