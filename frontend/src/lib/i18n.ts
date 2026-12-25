import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'

const en = {
  translation: {
    app: { title: 'CKB IDMS', subtitle: 'Invoice Delivery Management' },
    nav: {
      dashboard: 'Dashboard', uploads: 'Excel Upload', invoices: 'Invoices', board: 'Delivery Board',
      planning: 'Trip Planning', trips: 'Trips', map: 'Delivery Map', exceptions: 'Returns & Exceptions', handovers: 'Invoice & Cash Handover',
      master: 'Master Data', settings: 'Settings', users: 'Users & Roles', reports: 'Reports', alerts: 'Alerts',
      group: { overview: 'Overview', orders: 'Orders', delivery: 'Delivery', finance: 'Finance', admin: 'Administration' },
    },
    common: {
      login: 'Log in', logout: 'Log out', myProfile: 'My profile', save: 'Save', cancel: 'Cancel', delete: 'Delete',
      search: 'Search', loading: 'Loading…', actions: 'Actions', status: 'Status', date: 'Date',
      confirm: 'Confirm', approve: 'Approve', print: 'Print', driverApp: 'Driver app',
    },
    login: { title: 'Office login', identifier: 'Email or phone', password: 'Password', failed: 'Login failed', expired: 'You were logged out because there was no activity. Please log in again.' },
  },
}

const kh = {
  translation: {
    app: { title: 'CKB IDMS', subtitle: 'ការគ្រប់គ្រងការដឹកជញ្ជូនវិក្កយបត្រ' },
    nav: {
      dashboard: 'ផ្ទាំងគ្រប់គ្រង', uploads: 'ផ្ទុក Excel', invoices: 'វិក្កយបត្រ', board: 'ក្ដារដឹកជញ្ជូន',
      planning: 'រៀបចំដំណើរ', trips: 'ដំណើរ', map: 'ផែនទីដឹកជញ្ជូន', exceptions: 'ការត្រឡប់ និងករណីលើកលែង', handovers: 'ប្រគល់វិក្កយបត្រ និងសាច់ប្រាក់',
      master: 'ទិន្នន័យមូលដ្ឋាន', settings: 'ការកំណត់', users: 'អ្នកប្រើ និងតួនាទី', reports: 'របាយការណ៍', alerts: 'ការជូនដំណឹង',
      group: { overview: 'ទិដ្ឋភាពទូទៅ', orders: 'ការបញ្ជាទិញ', delivery: 'ការដឹកជញ្ជូន', finance: 'ហិរញ្ញវត្ថុ', admin: 'ការគ្រប់គ្រងប្រព័ន្ធ' },
    },
    common: {
      login: 'ចូលគណនី', logout: 'ចេញគណនី', myProfile: 'ប្រវត្តិរូបរបស់ខ្ញុំ', save: 'រក្សាទុក', cancel: 'បោះបង់', delete: 'លុប',
      search: 'ស្វែងរក', loading: 'កំពុងផ្ទុក…', actions: 'សកម្មភាព', status: 'ស្ថានភាព', date: 'កាលបរិច្ឆេទ',
      confirm: 'បញ្ជាក់', approve: 'អនុម័ត', print: 'បោះពុម្ព', driverApp: 'កម្មវិធីអ្នកបើកបរ',
    },
    login: { title: 'ចូលគណនីការិយាល័យ', identifier: 'អ៊ីមែល ឬលេខទូរសព្ទ', password: 'ពាក្យសម្ងាត់', failed: 'ចូលគណនីបរាជ័យ', expired: 'អ្នកត្រូវបានចាកចេញដោយស្វ័យប្រវត្តិ ព្រោះគ្មានសកម្មភាព។ សូមចូលគណនីម្ដងទៀត។' },
  },
}

void i18n.use(initReactI18next).init({
  resources: { en, kh },
  lng: localStorage.getItem('idms_lang') || 'en',
  fallbackLng: 'en',
  interpolation: { escapeValue: false },
})

export function setLanguage(lng: string): void {
  localStorage.setItem('idms_lang', lng)
  void i18n.changeLanguage(lng)
}

export default i18n
