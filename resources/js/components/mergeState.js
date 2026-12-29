/**
 * Applies the saved order and visibility to the columns the table has now. Columns that were not there
 * when the state was saved are inserted at their default position, and ones that are gone are dropped.
 */
export function mergeState(saved, columns) {

    const has = (list, { attribute }) => list.some(column => column.attribute === attribute)
    const known = Array.isArray(saved) ? saved : []
    const merged = known.filter(column => has(columns, column))

    columns.forEach((column, index) => {
        if (!has(known, column)) {
            merged.splice(index, 0, { ...column })
        }
    })

    return merged

}
