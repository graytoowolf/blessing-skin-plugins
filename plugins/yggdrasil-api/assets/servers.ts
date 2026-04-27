const { notify, t, fetch } = globalThis.blessing

const AVATAR_COLORS = ['#3b82f6','#10b981','#f59e0b','#ef4444','#8b5cf6','#ec4899','#06b6d4','#f97316']

function getAvatarColor(name: string): string {
  let hash = 0
  for (let i = 0; i < name.length; i++) {
    hash = name.charCodeAt(i) + ((hash << 5) - hash)
  }
  return AVATAR_COLORS[Math.abs(hash) % AVATAR_COLORS.length]
}

function getInitials(name: string): string {
  if (!name) return '?'
  const parts = name.trim().split(/\s+/)
  if (parts.length >= 2) {
    return (parts[0][0] + parts[1][0]).toUpperCase()
  }
  return name.substring(0, 2).toUpperCase()
}

function createAvatarElement(userName: string, size: string = '32px'): HTMLElement {
  const container = document.createElement('span')
  const fontSize = parseInt(size) > 30 ? '12px' : '10px'
  const color = getAvatarColor(userName || '')
  const initials = getInitials(userName || 'U')

  const fallback = document.createElement('span')
  fallback.className = 'rounded-circle d-inline-flex align-items-center justify-content-center text-white font-weight-bold'
  fallback.style.width = size
  fallback.style.height = size
  fallback.style.fontSize = fontSize
  fallback.style.backgroundColor = color
  fallback.title = userName || '-'
  fallback.textContent = initials

  container.appendChild(fallback)
  return container
}

function getTemplate(id: string): HTMLTemplateElement {
  return document.getElementById(id) as HTMLTemplateElement
}

function cloneTemplate(id: string): HTMLElement {
  const template = getTemplate(id)
  const fragment = template.content.cloneNode(true) as DocumentFragment
  const firstElement = fragment.firstElementChild as HTMLElement
  return firstElement || fragment as unknown as HTMLElement
}

function createEmptyRow(message: string, colspan: number): HTMLElement {
  const row = cloneTemplate('tpl-empty-row')
  const td = row.querySelector('.f-message')
  if (td) {
    td.setAttribute('colspan', colspan.toString())
    td.textContent = message
  }
  return row
}

function loadServers() {
  $.get('/user/servers/list').done((data: { servers: any[] }) => {
    const tbody = document.getElementById('servers-list')
    if (!tbody) return
    tbody.innerHTML = ''

    if (data.servers.length === 0) {
      tbody.appendChild(createEmptyRow(t('yggdrasil-api.server.manage.no_data'), 6))
      return
    }

    data.servers.forEach((server: any) => {
      const joinModeText = server.join_mode === 'free_join'
        ? t('yggdrasil-api.server.manage.free_join')
        : t('yggdrasil-api.server.manage.approval_required')

      const leaveTitle = server.role === 'admin'
        ? t('yggdrasil-api.server.manage.confirm_dissolve')
        : t('yggdrasil-api.server.page.confirm_leave')

      const row = cloneTemplate('tpl-server-row')
      const avatarEl = row.querySelector('.f-avatar')
      const nameEl = row.querySelector('.f-name')
      const idEl = row.querySelector('.f-id')
      const joinModeEl = row.querySelector('.f-join-mode')
      const roleBadgeEl = row.querySelector('.f-role-badge')
      const memberCountEl = row.querySelector('.f-member-count')
      const viewBtn = row.querySelector('.view-server-btn')
      const manageBtn = row.querySelector('.manage-btn')
      const leaveBtn = row.querySelector('.leave-server-btn')

      if (avatarEl) avatarEl.appendChild(createAvatarElement(server.name))
      if (nameEl) nameEl.textContent = server.name
      if (idEl) idEl.textContent = server.id.toString()
      if (joinModeEl) joinModeEl.textContent = joinModeText

      if (roleBadgeEl) {
        if (server.role === 'owner') {
          roleBadgeEl.classList.add('badge-warning')
          roleBadgeEl.textContent = t('yggdrasil-api.server.manage.owner')
        } else if (server.role === 'admin') {
          roleBadgeEl.classList.add('badge-primary')
          roleBadgeEl.textContent = t('yggdrasil-api.server.manage.admin')
        } else {
          roleBadgeEl.classList.add('badge-secondary')
          roleBadgeEl.textContent = t('yggdrasil-api.server.manage.member')
        }
      }

      if (memberCountEl) memberCountEl.textContent = server.member_count.toString()

      if (viewBtn) {
        viewBtn.setAttribute('data-id', server.id.toString())
        viewBtn.setAttribute('title', t('yggdrasil-api.server.page.server_detail'))
      }

      if (server.role === 'owner' || server.role === 'admin') {
        if (manageBtn) {
          manageBtn.setAttribute('href', `/user/servers/${server.id}/manage`)
          manageBtn.setAttribute('title', t('yggdrasil-api.server.manage.title'))
        }
        row.setAttribute('data-manage-url', `/user/servers/${server.id}/manage`)
        row.style.cursor = 'pointer'
      } else {
        if (manageBtn) manageBtn.remove()
      }

      if (leaveBtn) {
        leaveBtn.setAttribute('data-id', server.id.toString())
        leaveBtn.setAttribute('data-role', server.role)
        leaveBtn.setAttribute('title', leaveTitle)
      }

      tbody.appendChild(row)
    })
  })
}

$(() => {
  loadServers()

  $('input[name="join-mode-radio"]').change(function() {
    const serverJoinMode = document.getElementById('server-join-mode') as HTMLInputElement
    if (serverJoinMode) {
      serverJoinMode.value = $(this).val() as string
    }
  })

  $('#create-server-btn').click(async () => {
    const nameInput = document.getElementById('server-name') as HTMLInputElement
    const descInput = document.getElementById('server-description') as HTMLTextAreaElement
    const joinModeInput = document.getElementById('server-join-mode') as HTMLInputElement

    const name = nameInput ? nameInput.value : ''
    const description = descInput ? descInput.value : ''
    const joinMode = joinModeInput ? joinModeInput.value : 'free_join'

    if (!name) {
      notify.toast.error(t('yggdrasil-api.server.page.name_required'))
      return
    }

    const response = await fetch.post('/user/servers', {
      name,
      description,
      join_mode: joinMode
    })

    if (response.code === 0) {
      notify.toast.success(response.message)
      if (nameInput) nameInput.value = ''
      if (descInput) descInput.value = ''
      loadServers()
    } else {
      notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
    }
  })

  $('#join-server-btn').click(async () => {
    const serverIdInput = document.getElementById('join-server-id') as HTMLInputElement
    const serverId = serverIdInput ? serverIdInput.value : ''
    if (!serverId) {
      notify.toast.error(t('yggdrasil-api.server.page.server_id_required'))
      return
    }
    const response = await fetch.post('/user/servers/join', { server_id: serverId })
    if (response.code === 0) {
      notify.toast.success(response.message)
      if (serverIdInput) serverIdInput.value = ''
      loadServers()
    } else {
      notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
    }
  })

  $('#use-invite-btn').click(async () => {
    const inviteCodeInput = document.getElementById('invite-code') as HTMLInputElement
    const code = inviteCodeInput ? inviteCodeInput.value : ''
    if (!code) {
      notify.toast.error(t('yggdrasil-api.server.page.invite_code_required'))
      return
    }
    const response = await fetch.post('/user/servers/join', { invite_code: code })
    if (response.code === 0) {
      notify.toast.success(response.message)
      if (inviteCodeInput) inviteCodeInput.value = ''
      loadServers()
    } else {
      notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
    }
  })

  $(document).on('click', '.view-server-btn', function() {
    const id = $(this).data('id')
    $.get(`/user/servers/${id}`).done((data: any) => {
      const joinModeText = data.join_mode === 'free_join'
        ? t('yggdrasil-api.server.manage.free_join')
        : t('yggdrasil-api.server.manage.approval_required')

      const detail = cloneTemplate('tpl-server-detail')
      const avatarEl = detail.querySelector('.f-avatar')
      const nameEl = detail.querySelector('.f-name')
      const idEl = detail.querySelector('.f-id')
      const joinModeLabelEl = detail.querySelector('.f-join-mode-label')
      const joinModeEl = detail.querySelector('.f-join-mode')
      const memberCountLabelEl = detail.querySelector('.f-member-count-label')
      const memberCountEl = detail.querySelector('.f-member-count')
      const descContainer = detail.querySelector('.f-description-container')
      const descLabelEl = detail.querySelector('.f-description-label')
      const descEl = detail.querySelector('.f-description')
      const apiUrlLabelEl = detail.querySelector('.f-api-url-label')
      const apiUrlEl = detail.querySelector('.f-api-url')

      if (avatarEl) avatarEl.appendChild(createAvatarElement(data.name, '40px'))
      if (nameEl) nameEl.textContent = data.name
      if (idEl) idEl.textContent = data.id.toString()
      if (joinModeLabelEl) joinModeLabelEl.textContent = t('yggdrasil-api.server.manage.join_mode') + ':'
      if (joinModeEl) joinModeEl.textContent = joinModeText
      if (memberCountLabelEl) memberCountLabelEl.textContent = t('yggdrasil-api.server.manage.members') + ':'
      if (memberCountEl) memberCountEl.textContent = data.member_count.toString()

      if (data.description) {
        if (descLabelEl) descLabelEl.textContent = t('yggdrasil-api.server.manage.description') + ':'
        if (descEl) descEl.textContent = data.description
      } else {
        if (descContainer) descContainer.remove()
      }

      if (apiUrlLabelEl) apiUrlLabelEl.textContent = t('yggdrasil-api.server.manage.api_url') + ':'
      if (apiUrlEl) apiUrlEl.textContent = `${window.location.origin}/api/yggdrasil/${data.id}`

      const contentEl = document.getElementById('server-detail-content')
      if (contentEl) {
        contentEl.innerHTML = ''
        contentEl.appendChild(detail)
      }

      const modal = document.getElementById('server-detail-modal')
      if (modal) {
        $(modal).modal('show')
      }
    })
  })

  $(document).on('dblclick', '#servers-list tr[data-manage-url]', function() {
    const url = $(this).data('manage-url')
    if (url) {
      window.location.href = url
    }
  })

  $(document).on('click', '.leave-server-btn', async function() {
    const id = $(this).data('id')
    const role = $(this).data('role')

    if (role === 'admin') {
      if (!confirm(t('yggdrasil-api.server.manage.confirm_dissolve'))) return
    } else {
      if (!confirm(t('yggdrasil-api.server.page.confirm_leave'))) return
    }

    const response = await fetch.del(`/user/servers/${id}`)
    if (response.code === 0) {
      notify.toast.success(response.message)
      loadServers()
    } else {
      notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
    }
  })
})
