import { stopHerdServer, useHerd } from './support/herd';

/** Fine degli E2E: con Herd si toglie il server dedicato sulla porta 8001 (support/herd.ts). */
export default function globalTeardown(): void {
    if (useHerd()) {
        stopHerdServer();
    }
}
