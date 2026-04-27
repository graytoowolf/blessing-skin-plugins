const { notify, t, fetch } = globalThis.blessing

let currentServerId: number | null = null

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

function createAvatarElement(userName: string, userId: number | null, size: string = '28px'): HTMLElement {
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

  if (userId) {
    const img = document.createElement('img')
    img.className = 'rounded-circle'
    img.src = `/avatar/user/${userId}?size=${parseInt(size)}`
    img.style.width = size
    img.style.height = size
    img.style.objectFit = 'cover'
    img.title = userName || '-'
    img.onerror = () => {
      img.replaceWith(fallback)
    }
    container.appendChild(img)
  } else {
    container.appendChild(fallback)
  }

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
  $.get('/admin/yggdrasil-servers/list').done((data: { servers: any[] }) => {
    const tbody = document.getElementById('servers-list')
    if (!tbody) return
    tbody.innerHTML = ''

    if (data.servers.length === 0) {
      tbody.appendChild(createEmptyRow(t('yggdrasil-api.server.manage.no_data'), 8))
      return
    }

    data.servers.forEach((server: any) => {
      const ownerName = server.owner ? server.owner.nickname : '-'
      const ownerId = server.owner ? server.owner.uid : null
      const joinModeText = server.join_mode === 'free_join'
        ? t('yggdrasil-api.server.manage.free_join')
        : t('yggdrasil-api.server.manage.approval_required')

      const row = cloneTemplate('tpl-admin-server-row')
      const idEl = row.querySelector('.f-id')
      const nameEl = row.querySelector('.f-name')
      const descEl = row.querySelector('.f-description')
      const avatarEl = row.querySelector('.f-avatar')
      const ownerEl = row.querySelector('.f-owner')
      const joinModeEl = row.querySelector('.f-join-mode')
      const memberCountEl = row.querySelector('.f-member-count')
      const createdAtEl = row.querySelector('.f-created-at')
      const viewBtn = row.querySelector('.view-server-btn')
      const deleteBtn = row.querySelector('.delete-server-btn')

      if (idEl) idEl.textContent = server.id.toString()
      if (nameEl) nameEl.textContent = server.name
      if (descEl) descEl.textContent = server.description || '-'
      if (avatarEl) avatarEl.appendChild(createAvatarElement(ownerName, ownerId, '24px'))
      if (ownerEl) ownerEl.textContent = ownerName
      if (joinModeEl) joinModeEl.textContent = joinModeText
      if (memberCountEl) memberCountEl.textContent = server.member_count.toString()
      if (createdAtEl) createdAtEl.textContent = server.created_at
      if (viewBtn) {
        viewBtn.setAttribute('data-id', server.id.toString())
        viewBtn.setAttribute('title', t('yggdrasil-api.server.page.server_detail'))
      }
      if (deleteBtn) {
        deleteBtn.setAttribute('data-id', server.id.toString())
        deleteBtn.setAttribute('title', t('yggdrasil-api.server.admin.confirm_delete'))
      }

      tbody.appendChild(row)
    })
  })
}

function loadServerDetail(id: number) {
  currentServerId = id
  $.get(`/admin/yggdrasil-servers/${id}`).done((data: any) => {
    const detailId = document.getElementById('detail-id') as HTMLInputElement
    const detailApiUrl = document.getElementById('detail-api-url') as HTMLInputElement
    const detailName = document.getElementById('detail-name') as HTMLInputElement
    const detailDesc = document.getElementById('detail-description') as HTMLInputElement
    const detailRequireServer = document.getElementById('detail-require-server') as HTMLInputElement

    if (detailId) detailId.value = data.id
    if (detailApiUrl) detailApiUrl.value = `${window.location.origin}/api/yggdrasil/${data.id}`
    if (detailName) detailName.value = data.name
    if (detailDesc) detailDesc.value = data.description || ''
    if (detailRequireServer) detailRequireServer.checked = data.require_server_for_join

    const joinModeRadio = document.querySelector(`input[name="detail-join-mode"][value="${data.join_mode}"]`) as HTMLInputElement
    if (joinModeRadio) joinModeRadio.checked = true

    const membersTbody = document.getElementById('detail-members')
    if (!membersTbody) return
    membersTbody.innerHTML = ''

    if (!data.members || data.members.length === 0) {
      membersTbody.appendChild(createEmptyRow(t('yggdrasil-api.server.manage.no_data'), 4))
      return
    }

    data.members.forEach((m: any) => {
      const userName = m.user ? m.user.nickname : '-'
      const userId = m.user ? m.user.uid : null

      const row = cloneTemplate('tpl-admin-member-row')
      const avatarEl = row.querySelector('.f-avatar')
      const userNameEl = row.querySelector('.f-user-name')
      const banInfoEl = row.querySelector('.f-ban-info')
      const roleBadgeEl = row.querySelector('.f-role-badge')
      const statusBadgeEl = row.querySelector('.f-status-badge')
      const unbanBtn = row.querySelector('.unban-btn')
      const banBtn = row.querySelector('.ban-btn')
      const removeBtn = row.querySelector('.remove-member-btn')

      if (avatarEl) avatarEl.appendChild(createAvatarElement(userName, userId, '24px'))
      if (userNameEl) userNameEl.textContent = userName

      if (roleBadgeEl) {
        if (m.role === 'owner') {
          roleBadgeEl.classList.add('badge-warning')
          roleBadgeEl.textContent = t('yggdrasil-api.server.manage.owner')
        } else if (m.role === 'admin') {
          roleBadgeEl.classList.add('badge-primary')
          roleBadgeEl.textContent = t('yggdrasil-api.server.manage.admin')
        } else {
          roleBadgeEl.classList.add('badge-secondary')
          roleBadgeEl.textContent = t('yggdrasil-api.server.manage.member')
        }
      }

      if (statusBadgeEl) {
        if (m.status === 'banned') {
          statusBadgeEl.classList.add('badge-danger')
          statusBadgeEl.textContent = t('yggdrasil-api.server.manage.status_banned')
          if (banInfoEl && m.ban_reason) {
            banInfoEl.textContent = m.ban_reason
          }
        } else {
          statusBadgeEl.classList.add('badge-success')
          statusBadgeEl.textContent = t('yggdrasil-api.server.manage.status_normal')
        }
      }

      if (m.status === 'banned') {
        if (unbanBtn) {
          unbanBtn.setAttribute('data-id', m.user_id.toString())
          unbanBtn.setAttribute('title', t('yggdrasil-api.server.manage.unban'))
        }
        if (banBtn) banBtn.remove()
      } else {
        if (banBtn) {
          banBtn.setAttribute('data-id', m.user_id.toString())
          banBtn.setAttribute('data-name', userName)
          banBtn.setAttribute('title', t('yggdrasil-api.server.manage.ban'))
        }
        if (unbanBtn) unbanBtn.remove()
      }

      if (removeBtn) {
        removeBtn.setAttribute('data-id', m.user_id.toString())
        removeBtn.setAttribute('title', t('yggdrasil-api.server.manage.remove'))
      }

      membersTbody.appendChild(row)
    })

    const modal = document.getElementById('server-detail-modal')
    if (modal) {
      $(modal).modal('show')
    }
  })
}

$(() => {
  loadServers()

  $(document).on('click', '.view-server-btn', function() {
    loadServerDetail($(this).data('id'))
  })

  $('#save-server-btn').click(async () => {
    if (!currentServerId) return
    try {
      const response = await fetch.put(`/admin/yggdrasil-servers/${currentServerId}`, {
        name: $('#detail-name').val(),
        description: $('#detail-description').val(),
        join_mode: $('input[name="detail-join-mode"]:checked').val(),
        require_server_for_join: $('#detail-require-server').is(':checked')
      })
      if (response.code === 0) {
        notify.toast.success(response.message)
        loadServers()
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })

  $('#delete-server-btn').click(async () => {
    if (!currentServerId) return
    if (!confirm(t('yggdrasil-api.server.admin.confirm_delete'))) return
    try {
      const response = await fetch.del(`/admin/yggdrasil-servers/${currentServerId}`)
      if (response.code === 0) {
        notify.toast.success(response.message)
        const modal = document.getElementById('server-detail-modal')
        if (modal) {
          $(modal).modal('hide')
        }
        loadServers()
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })

  $(document).on('click', '.delete-server-btn', async function() {
    const id = $(this).data('id')
    if (!confirm(t('yggdrasil-api.server.admin.confirm_delete'))) return
    try {
      const response = await fetch.del(`/admin/yggdrasil-servers/${id}`)
      if (response.code === 0) {
        notify.toast.success(response.message)
        loadServers()
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })

  $(document).on('click', '.remove-member-btn', async function() {
    const userId = $(this).data('id')
    if (!confirm(t('yggdrasil-api.server.admin.confirm_remove'))) return
    try {
      const response = await fetch.del(`/admin/yggdrasil-servers/${currentServerId}/members/${userId}`)
      if (response.code === 0) {
        notify.toast.success(response.message)
        loadServerDetail(currentServerId!)
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })

  $(document).on('click', '.ban-btn', async function() {
    const userId = $(this).data('id')
    const userName = $(this).data('name')
    const banReason = prompt(t('yggdrasil-api.server.manage.ban_reason_prompt').replace('{user}', userName))
    if (banReason === null) return
    try {
      const response = await fetch.post(`/admin/yggdrasil-servers/${currentServerId}/bans/${userId}`, { reason: banReason })
      if (response.code === 0) {
        notify.toast.success(response.message)
        loadServerDetail(currentServerId!)
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })

  $(document).on('click', '.unban-btn', async function() {
    const userId = $(this).data('id')
    try {
      const response = await fetch.del(`/admin/yggdrasil-servers/${currentServerId}/bans/${userId}`)
      if (response.code === 0) {
        notify.toast.success(response.message)
        loadServerDetail(currentServerId!)
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })
})
