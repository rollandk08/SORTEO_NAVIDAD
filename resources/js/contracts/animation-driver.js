/**
 * Contract for the next phase. GSAP is installed but not loaded or executed.
 * Implementations must respect prefers-reduced-motion, release resources on
 * destroy(), and never receive private assignment data.
 * @typedef {Object} AnimationDriver
 * @property {(root: HTMLElement) => void} mount
 * @property {() => Promise<void>} celebrate
 * @property {() => void} destroy
 */
export {};
