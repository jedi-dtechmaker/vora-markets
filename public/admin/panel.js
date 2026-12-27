const sidebar = document.querySelector('.admin-sidebar')
const sidebarToggle = document.querySelector('.admin-sidebar-toggle')

if (sidebar && sidebarToggle) {
  const setExpanded = expanded => {
    sidebar.classList.toggle('is-expanded', expanded)
    sidebarToggle.setAttribute('aria-expanded', String(expanded))
    sidebarToggle.setAttribute('aria-label', expanded ? 'Collapse admin navigation' : 'Expand admin navigation')
    sidebarToggle.firstElementChild.textContent = expanded ? '×' : '☰'
  }

  sidebarToggle.addEventListener('click', () => setExpanded(!sidebar.classList.contains('is-expanded')))
  document.addEventListener('click', event => {
    if (!sidebar.contains(event.target)) setExpanded(false)
  })
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && sidebar.classList.contains('is-expanded')) {
      setExpanded(false)
      sidebarToggle.focus()
    }
  })
  window.matchMedia('(max-width: 560px)').addEventListener('change', event => {
    if (!event.matches) setExpanded(false)
  })
}
