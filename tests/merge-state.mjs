/**
 * Run with: node tests/merge-state.mjs
 */
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const source = readFileSync(new URL('../resources/js/components/mergeState.js', import.meta.url))
const { mergeState } = await import(`data:text/javascript;base64,${ source.toString('base64') }`)

const column = (attribute, visible = true) => ({ attribute, label: attribute, visible })
const defaults = [ column('id'), column('name'), column('price') ]

const initial = mergeState(true, defaults)
assert.deepEqual(initial, defaults, 'defaults are used when nothing is saved')
initial[ 0 ].visible = false
assert.equal(defaults[ 0 ].visible, true, 'defaults are copied, so changing the state leaves them alone')

const saved = [ column('price'), column('id'), column('name', false) ]
assert.deepEqual(mergeState(saved, defaults), saved, 'saved order and visibility are kept')

assert.deepEqual(
    mergeState(saved, [ column('id'), column('sku', false), column('name'), column('price') ]),
    [ column('price'), column('sku', false), column('id'), column('name', false) ],
    'new columns are inserted at their default position with their default visibility',
)

assert.deepEqual(
    mergeState(saved, [ column('name'), column('price') ]),
    [ column('price'), column('name', false) ],
    'removed columns are dropped',
)

console.log('ok')
