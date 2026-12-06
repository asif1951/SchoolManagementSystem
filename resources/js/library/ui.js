export { input, select, area, label, panel, primary, plain, small } from '@/certificates/ui'

export const money = (n) => Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })

export const SCOPE = {
    school: { name: 'School Book Library', badge: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' },
    business: { name: 'School Business Library', badge: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' },
}

export const KIND = {
    receive: 'Received', distribute: 'Given to student', return: 'Taken back', damaged: 'Damaged', lost: 'Lost', purchase: 'Purchase', purchase_return: 'Purchase return',
    sale: 'Sale', sale_return: 'Sale return', transfer_in: 'Transfer in', transfer_out: 'Transfer out', adjust: 'Adjustment',
    refund_in: 'Refund received', refund_out: 'Refund given', income: 'Income', expense: 'Expense',
}

export const STATUS_CLASS = {
    issued: 'bg-blue-100 text-blue-700', returned: 'bg-emerald-100 text-emerald-700', damaged: 'bg-amber-100 text-amber-700', lost: 'bg-red-100 text-red-700',
    pending: 'bg-amber-100 text-amber-700', approved: 'bg-emerald-100 text-emerald-700', rejected: 'bg-red-100 text-red-700',
}
