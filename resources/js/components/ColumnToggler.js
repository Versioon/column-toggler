import isEqual from 'lodash/isEqual'
import cloneDeep from 'lodash/cloneDeep'
import { useLocalization } from 'laravel-nova'

export function toList(state) {
    return state.filter(({visible}) => visible).map(({attribute}) => attribute)
}

export function encode(state) {
    return btoa(unescape(encodeURIComponent(JSON.stringify(state))))
}

export function decode(state) {
    return state ? JSON.parse(decodeURIComponent(escape(atob(state)))) : null
}

// Saves made since the page was loaded, because navigating back restores an older Nova.config().
const savedStates = {}

// Saves are sent one at a time, so that the last change made is also the last one to be stored.
let saveQueue = Promise.resolve()

// Impersonating switches the user without reloading the page, so this must not be shared between users.
function savedStateKey(key) {
    return `${Nova.config('userId')}/${key}`
}

export function getState(...table) {

    const key = generateCacheKey(...table)
    const userState = Nova.config('column_toggler').state

    if (userState) {
        return cloneDeep(savedStates[savedStateKey(key)] ?? userState[key] ?? true)
    }

    try {
        return decode(localStorage.getItem(key)) ?? true
    } catch {
        // Runs inside data(), so unreadable state must not take the whole table down with it.
        return true
    }

}

export function saveState(state, ...table) {

    const key = generateCacheKey(...table)

    if (!Nova.config('column_toggler').state) {
        localStorage.setItem(key, encode(state))
        return
    }

    const payload = cloneDeep(state)

    savedStates[savedStateKey(key)] = payload

    saveQueue = saveQueue
        .then(() => Nova.request().put('/nova-vendor/column-toggler', { key, state: payload }))
        .catch(() => Nova.error(useLocalization().__('The column settings could not be saved.')))

}

export function generateCacheKey(resourceName, lens, viaResource, viaRelationship) {
    return [
        'column-toggler',
        resourceName,
        lens,
        Nova.config('column_toggler').enable_sorting,
        // Relationship tables have other columns than the index, e.g. without the one of the parent resource.
        ...(viaRelationship ? [viaResource, viaRelationship] : []),
    ].join('/')
}

export function registerMixin(component) {

    if (component.computed.resourceRequestQueryString === undefined) {
        component = component.mixins.find(({computed}) => typeof computed.resourceRequestQueryString === 'function')
    }

    const originalResourceRequestQueryString = component.computed.resourceRequestQueryString

    component.mixins.push({
        created() {
            Nova.$on(this.columnTogglerEventKey, this.columnTogglerOnStateChange)
        },
        unmounted() {
            Nova.$off(this.columnTogglerEventKey, this.columnTogglerOnStateChange)
        },
        data() {
            return {
                columnTogglerState: getState(this.resourceName, this.lens, this.viaResource, this.viaRelationship),
            }
        },
        methods: {
            columnTogglerOnStateChange(state) {

                const currentState = this.columnTogglerState

                if (isEqual(state, currentState) === false) {

                    this.columnTogglerState = cloneDeep(state)

                    // Otherwise these are just the defaults of the very first request, not a change made by the user.
                    if (currentState !== true) {
                        saveState(state, this.resourceName, this.lens, this.viaResource, this.viaRelationship)
                        this.getResources()
                    }

                }

            },
        },
        computed: {
            columnTogglerEventKey() {
                return `column-toggler:state-changed:${[this.resourceName, this.lens, this.actionQueryString?.viaRelationship].filter(Boolean).join('/')}`
            },
            columnTogglerEncodedColumns() {

                if (typeof this.columnTogglerState === 'boolean') {
                    return this.columnTogglerState
                }
                const columns = toList(this.columnTogglerState)

                if (columns.length === 0) {
                    return false
                }

                return encode(columns)

            },
        },
    })

    component.computed.resourceRequestQueryString = function () {
        return {
            ...originalResourceRequestQueryString.call(this),
            columnToggler: this.columnTogglerEncodedColumns,
        }
    }

}
