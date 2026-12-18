import { describe, expect, it } from 'vitest'
import { changePermission, parseChange, type PermissionItem } from './rolePermissions'

const item = (name: string, requires: string[] = []): PermissionItem => ({ name, group: 'G', label: name, opens: '', requires })
const items = [item('view'), item('cancel', ['view']), item('reports')]

describe('changePermission', () => {
  it('adds what the permission needs', () => {
    expect(changePermission(items, ['reports'], 'cancel', true)).toEqual(['reports', 'cancel', 'view'])
  })

  it('removes the permissions that need it', () => {
    expect(changePermission(items, ['view', 'cancel', 'reports'], 'view', false)).toEqual(['reports'])
  })
})

describe('parseChange', () => {
  it('splits a note into added and removed names', () => {
    expect(parseChange('Added: See invoices, Cancel invoices\nRemoved: See reports')).toEqual({ added: ['See invoices', 'Cancel invoices'], removed: ['See reports'] })
  })

  it('handles an empty note', () => {
    expect(parseChange(null)).toEqual({ added: [], removed: [] })
  })
})
