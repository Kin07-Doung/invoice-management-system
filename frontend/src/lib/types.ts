export interface ApiUser {
  id: number
  name: string
  email: string
  phone?: string | null
  active: boolean
  roles: string[]
  permissions?: string[]
  telegram_chat_id?: string | null
}

export interface PageMeta {
  current_page: number
  last_page: number
  total: number
}
