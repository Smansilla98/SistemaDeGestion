import type { ComponentType } from 'react';

/**
 * Catálogo de islas React disponibles para Blade. La clave es el valor de `data-react-island`.
 * Cada componente recibe sus props desde `data-react-props` (JSON generado con json_encode en Blade).
 *
 * Para agregar una isla: crear el componente, registrarlo acá y usar en Blade:
 *   <div data-react-island="nombre" data-react-props="{{ json_encode($props) }}"></div>
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any -- cada isla define sus props
export type IslandComponent = ComponentType<any>;

import { DashboardKpis } from './DashboardKpis';
import { DashboardPaneles } from './DashboardPaneles';

export const islands: Record<string, IslandComponent> = {
    'dashboard-kpis': DashboardKpis,
    'dashboard-paneles': DashboardPaneles,
};
