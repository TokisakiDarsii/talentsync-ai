import { useEffect, useState } from 'react'
import { listCategories } from '../api/jobs'

export default function useCategories() {
  const [categories, setCategories] = useState([])
  useEffect(() => {
    let off = false
    listCategories().then((c) => { if (!off) setCategories(c) }).catch(() => {})
    return () => { off = true }
  }, [])
  return categories
}