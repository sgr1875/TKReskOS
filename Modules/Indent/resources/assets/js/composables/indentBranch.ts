import { ref, watch } from 'vue'

const STORAGE_KEY = 'indent.branch_id'

function readStored(): number | null {
  if (typeof localStorage === 'undefined') return null
  const value = Number(localStorage.getItem(STORAGE_KEY))

  return value > 0 ? value : null
}

/** Branch the Indent pages act on. Unassigned users choose it; assigned users never need to. */
export const indentBranchId = ref<number | null>(readStored())

watch(indentBranchId, (value) => {
  if (typeof localStorage === 'undefined') return
  if (value) localStorage.setItem(STORAGE_KEY, String(value))
  else localStorage.removeItem(STORAGE_KEY)
})
