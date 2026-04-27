const { notify, t, fetch } = globalThis.blessing

declare const serverId: number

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

function createAvatarElement(userName: string, userId: number | null = null): HTMLElement {
  const container = document.createElement('span')
  const color = getAvatarColor(userName || '')
  const initials = getInitials(userName || 'U')

  const fallback = document.createElement('span')
  fallback.className = 'rounded-circle d-inline-flex align-items-center justify-content-center text-white font-weight-bold'
  fallback.style.width = '28px'
  fallback.style.height = '28px'
  fallback.style.fontSize = '11px'
  fallback.style.backgroundColor = color
  fallback.title = userName || '-'
  fallback.textContent = initials

  if (userId) {
    const img = document.createElement('img')
    img.className = 'rounded-circle'
    img.src = `/avatar/user/${userId}?size=28`
    img.style.width = '28px'
    img.style.height = '28px'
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

function loadMembers() {
  const statusSelect = document.getElementById('member-status-filter') as HTMLSelectElement
  const searchInput = document.getElementById('member-search') as HTMLInputElement

  const status = statusSelect ? statusSelect.value : ''
  const search = searchInput ? searchInput.value : ''

  const params = new URLSearchParams()
  if (status) params.append('status', status)
  if (search) params.append('search', search)

  $.get(`/user/servers/${serverId}/members?${params.toString()}`).done((data: { members: any[] }) => {
    const members = data.members || []
    const countEl = document.getElementById('members-count')
    if (countEl) countEl.textContent = members.length.toString()

    const tbody = document.getElementById('members-list')
    if (!tbody) return
    tbody.innerHTML = ''

    if (members.length === 0) {
      tbody.appendChild(createEmptyRow(t('yggdrasil-api.server.manage.no_data'), 5))
      return
    }

    members.forEach((m: any) => {
      const userName = m.user ? m.user.nickname : '-'
      const userUid = m.user ? m.user.uid : null
      const userId = m.user_id

      const row = cloneTemplate('tpl-member-row')
      const avatarEl = row.querySelector('.f-avatar')
      const userNameEl = row.querySelector('.f-user-name')
      const userIdEl = row.querySelector('.f-user-id')
      const banInfoEl = row.querySelector('.f-ban-info')
      const roleBadgeEl = row.querySelector('.f-role-badge')
      const statusBadgeEl = row.querySelector('.f-status-badge')
      const joinedAtEl = row.querySelector('.f-joined-at')
      const actionsEl = row.querySelector('.f-actions')

      if (avatarEl) avatarEl.appendChild(createAvatarElement(userName, userUid))
      if (userNameEl) userNameEl.textContent = userName
      if (userIdEl) userIdEl.textContent = userId.toString()
      if (joinedAtEl) joinedAtEl.textContent = m.joined_at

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
            const br = document.createElement('br')
            const small = document.createElement('small')
            small.className = 'text-danger'
            small.textContent = m.ban_reason
            banInfoEl.appendChild(br)
            banInfoEl.appendChild(small)
          }
        } else {
          statusBadgeEl.classList.add('badge-success')
          statusBadgeEl.textContent = t('yggdrasil-api.server.manage.status_normal')
        }
      }

      if (actionsEl) {
        if (m.role === 'owner') {
          const ownerBadge = document.createElement('span')
          ownerBadge.className = 'text-muted small'
          ownerBadge.textContent = t('yggdrasil-api.server.manage.owner_desc')
          actionsEl.appendChild(ownerBadge)
        } else if (m.status === 'banned') {
          const unbanBtn = document.createElement('button')
          unbanBtn.className = 'btn btn-sm btn-outline-success unban-btn'
          unbanBtn.setAttribute('data-id', m.user_id.toString())
          const icon = document.createElement('i')
          icon.className = 'fa fa-undo mr-1'
          unbanBtn.appendChild(icon)
          unbanBtn.appendChild(document.createTextNode(t('yggdrasil-api.server.manage.unban')))
          actionsEl.appendChild(unbanBtn)

          const removeBtn = document.createElement('button')
          removeBtn.className = 'btn btn-sm btn-outline-danger remove-member-btn ml-1'
          removeBtn.setAttribute('data-id', m.user_id.toString())
          removeBtn.setAttribute('title', t('yggdrasil-api.server.manage.remove'))
          const removeIcon = document.createElement('i')
          removeIcon.className = 'fa fa-trash'
          removeBtn.appendChild(removeIcon)
          actionsEl.appendChild(removeBtn)
        } else {
          if (m.role === 'admin') {
            const setMemberBtn = document.createElement('button')
            setMemberBtn.className = 'btn btn-sm btn-outline-secondary mr-1 set-member-btn'
            setMemberBtn.setAttribute('data-id', m.user_id.toString())
            setMemberBtn.textContent = t('yggdrasil-api.server.manage.set_member')
            actionsEl.appendChild(setMemberBtn)
          } else {
            const setAdminBtn = document.createElement('button')
            setAdminBtn.className = 'btn btn-sm btn-outline-primary mr-1 set-admin-btn'
            setAdminBtn.setAttribute('data-id', m.user_id.toString())
            setAdminBtn.textContent = t('yggdrasil-api.server.manage.set_admin')
            actionsEl.appendChild(setAdminBtn)
          }

          const banBtn = document.createElement('button')
          banBtn.className = 'btn btn-sm btn-outline-warning mr-1 ban-btn'
          banBtn.setAttribute('data-id', m.user_id.toString())
          banBtn.setAttribute('data-name', userName)
          banBtn.setAttribute('title', t('yggdrasil-api.server.manage.ban'))
          const banIcon = document.createElement('i')
          banIcon.className = 'fa fa-ban'
          banBtn.appendChild(banIcon)
          actionsEl.appendChild(banBtn)

          const removeBtn = document.createElement('button')
          removeBtn.className = 'btn btn-sm btn-outline-danger remove-member-btn'
          removeBtn.setAttribute('data-id', m.user_id.toString())
          removeBtn.setAttribute('title', t('yggdrasil-api.server.manage.remove'))
          const removeIcon = document.createElement('i')
          removeIcon.className = 'fa fa-trash'
          removeBtn.appendChild(removeIcon)
          actionsEl.appendChild(removeBtn)
        }
      }

      tbody.appendChild(row)
    })
  })
}

function loadInvites() {
  $.get(`/user/servers/${serverId}/invites`).done((data: { invites: any[] }) => {
    const invites = data.invites || []
    const countEl = document.getElementById('invites-count')
    if (countEl) countEl.textContent = invites.length.toString()

    const tbody = document.getElementById('invites-list')
    if (!tbody) return
    tbody.innerHTML = ''

    if (invites.length === 0) {
      tbody.appendChild(createEmptyRow(t('yggdrasil-api.server.manage.no_data'), 3))
      return
    }

    invites.forEach((i: any) => {
      const row = cloneTemplate('tpl-invite-row')
      const urlEl = row.querySelector('.f-invite-url')
      const copyBtn = row.querySelector('.copy-invite-btn')
      const statusBadgeEl = row.querySelector('.f-status-badge')
      const deleteBtn = row.querySelector('.delete-invite-btn')

      if (urlEl) {
        urlEl.textContent = i.invite_url
        urlEl.setAttribute('title', i.invite_url)
      }

      if (copyBtn) {
        copyBtn.setAttribute('data-url', i.invite_url)
        copyBtn.setAttribute('title', t('yggdrasil-api.server.manage.copy_link'))
      }

      if (statusBadgeEl) {
        if (i.is_valid) {
          statusBadgeEl.classList.add('badge-success')
          statusBadgeEl.textContent = t('yggdrasil-api.server.manage.valid')
        } else {
          statusBadgeEl.classList.add('badge-secondary')
          statusBadgeEl.textContent = t('yggdrasil-api.server.manage.expired')
        }
      }

      if (deleteBtn) {
        deleteBtn.setAttribute('data-id', i.id.toString())
        deleteBtn.setAttribute('title', t('yggdrasil-api.server.manage.delete'))
      }

      tbody.appendChild(row)
    })
  })
}

function loadApplications() {
  $.get(`/user/servers/${serverId}/applications`).done((data: { applications: any[] }) => {
    const apps = data.applications || []
    const countEl = document.getElementById('applications-count')
    if (countEl) countEl.textContent = apps.length.toString()

    const tbody = document.getElementById('applications-list')
    if (!tbody) return
    tbody.innerHTML = ''

    if (apps.length === 0) {
      tbody.appendChild(createEmptyRow(t('yggdrasil-api.server.manage.no_data'), 3))
      return
    }

    apps.forEach((a: any) => {
      const userName = a.user ? a.user.nickname : '-'
      const userUid = a.user ? a.user.uid : null

      const row = cloneTemplate('tpl-application-row')
      const avatarEl = row.querySelector('.f-avatar')
      const userNameEl = row.querySelector('.f-user-name')
      const appliedAtEl = row.querySelector('.f-applied-at')
      const approveBtn = row.querySelector('.approve-app-btn')
      const approveTextEl = row.querySelector('.f-approve-text')
      const rejectBtn = row.querySelector('.reject-app-btn')
      const rejectTextEl = row.querySelector('.f-reject-text')

      if (avatarEl) avatarEl.appendChild(createAvatarElement(userName, userUid))
      if (userNameEl) userNameEl.textContent = userName
      if (appliedAtEl) appliedAtEl.textContent = a.applied_at || '-'

      if (approveBtn) {
        approveBtn.setAttribute('data-id', a.id.toString())
      }
      if (approveTextEl) approveTextEl.textContent = t('yggdrasil-api.server.manage.approve')

      if (rejectBtn) {
        rejectBtn.setAttribute('data-id', a.id.toString())
      }
      if (rejectTextEl) rejectTextEl.textContent = t('yggdrasil-api.server.manage.reject')

      tbody.appendChild(row)
    })
  })
}

$(() => {
  loadMembers()
  loadInvites()
  loadApplications()

  $('#copy-api-url').click(() => {
    const apiUrlInput = document.getElementById('api-url') as HTMLInputElement
    const url = apiUrlInput ? apiUrlInput.value : ''
    navigator.clipboard.writeText(url).then(() => {
      notify.toast.success(t('yggdrasil-api.server.manage.copied'))
    })
  })

  $('#member-status-filter').on('change', () => {
    loadMembers()
  })

  $('#member-search-btn').on('click', () => {
    loadMembers()
  })

  $('#member-search').keypress((e) => {
    if (e.which === 13) loadMembers()
  })

  $('#update-server-btn').click(async () => {
    try {
      const serverNameInput = document.getElementById('server-name') as HTMLInputElement
      const serverDescInput = document.getElementById('server-description') as HTMLInputElement
      const requireServerCheckbox = document.getElementById('require-server-for-join') as HTMLInputElement
      const joinModeRadio = document.querySelector('input[name="server-join-mode"]:checked') as HTMLInputElement

      const response = await fetch.put(`/user/servers/${serverId}`, {
        name: serverNameInput ? serverNameInput.value : '',
        description: serverDescInput ? serverDescInput.value : '',
        join_mode: joinModeRadio ? joinModeRadio.value : 'free_join',
        require_server_for_join: requireServerCheckbox ? requireServerCheckbox.checked : false
      })
      if (response.code === 0) {
        notify.toast.success(response.message)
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
    if (!confirm(t('yggdrasil-api.server.manage.confirm_remove'))) return
    try {
      const response = await fetch.del(`/user/servers/${serverId}/members/${userId}`)
      if (response.code === 0) {
        notify.toast.success(response.message)
        loadMembers()
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })

  $(document).on('click', '.set-admin-btn, .set-member-btn, .btn-role[data-id]', async function() {
    const userId = $(this).data('id')
    const isSetAdmin = $(this).text().trim().includes(t('yggdrasil-api.server.manage.set_admin').replace(/\s/g, '')) ||
                       $(this).hasClass('set-admin-btn') ||
                       $(this).text().trim() === t('yggdrasil-api.server.manage.set_admin')
    const newRole = isSetAdmin ? 'admin' : 'member'
    try {
      const response = await fetch.put(`/user/servers/${serverId}/members/${userId}/role`, { role: newRole })
      if (response.code === 0) {
        notify.toast.success(response.message)
        loadMembers()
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
      const response = await fetch.post(`/user/servers/${serverId}/members/${userId}/ban`, { reason: banReason })
      if (response.code === 0) {
        notify.toast.success(response.message)
        const statusSelect = document.getElementById('member-status-filter') as HTMLSelectElement
        const searchInput = document.getElementById('member-search') as HTMLInputElement
        if (statusSelect) statusSelect.value = ''
        if (searchInput) searchInput.value = ''
        loadMembers()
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
      const response = await fetch.post(`/user/servers/${serverId}/members/${userId}/unban`)
      if (response.code === 0) {
        notify.toast.success(response.message)
        const statusSelect = document.getElementById('member-status-filter') as HTMLSelectElement
        const searchInput = document.getElementById('member-search') as HTMLInputElement
        if (statusSelect) statusSelect.value = ''
        if (searchInput) searchInput.value = ''
        loadMembers()
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })

  $('#create-invite-btn').click(async () => {
    const maxUsesInput = document.getElementById('invite-max-uses') as HTMLInputElement
    const expiresAtInput = document.getElementById('invite-expires') as HTMLInputElement

    const maxUses = maxUsesInput ? maxUsesInput.value : ''
    const expiresAt = expiresAtInput ? expiresAtInput.value : ''

    try {
      const response = await fetch.post(`/user/servers/${serverId}/invites`, {
        max_uses: maxUses || null,
        expires_at: expiresAt || null
      })
      if (response.code === 0) {
        const inviteUrl = response.invite.invite_url
        notify.toast.success(t('yggdrasil-api.server.manage.invite_created'))
        if (inviteUrl) {
          navigator.clipboard.writeText(inviteUrl).then(() => {
            notify.toast.info(t('yggdrasil-api.server.manage.link_copied'))
          })
        }
        if (maxUsesInput) maxUsesInput.value = ''
        if (expiresAtInput) expiresAtInput.value = ''
        loadInvites()
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })

  $(document).on('click', '.copy-invite-btn', function() {
    const url = $(this).data('url')
    if (url) {
      navigator.clipboard.writeText(url).then(() => {
        notify.toast.success(t('yggdrasil-api.server.manage.link_copied'))
      }).catch(() => {
        notify.toast.error(t('yggdrasil-api.server.page.error'))
      })
    }
  })

  $(document).on('click', '.delete-invite-btn', async function() {
    const inviteId = $(this).data('id')
    try {
      const response = await fetch.del(`/user/servers/${serverId}/invites/${inviteId}`)
      if (response.code === 0) {
        notify.toast.success(response.message)
        loadInvites()
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })

  $(document).on('click', '.approve-app-btn', async function() {
    const appId = $(this).data('id')
    try {
      const response = await fetch.post(`/user/servers/${serverId}/applications/${appId}/approve`)
      if (response.code === 0) {
        notify.toast.success(response.message)
        loadApplications()
        loadMembers()
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })

  $(document).on('click', '.reject-app-btn', async function() {
    const appId = $(this).data('id')
    try {
      const response = await fetch.post(`/user/servers/${serverId}/applications/${appId}/reject`)
      if (response.code === 0) {
        notify.toast.success(response.message)
        loadApplications()
      } else {
        notify.toast.error(response.message || t('yggdrasil-api.server.page.error'))
      }
    } catch (e) {
      console.error(e)
      notify.toast.error(t('yggdrasil-api.server.page.error'))
    }
  })
})
