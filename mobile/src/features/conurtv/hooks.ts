import { keepPreviousData, useQuery } from '@tanstack/react-query';

import { conurtvApi } from './api';

/**
 * Claves de Conur TV (administración). Van bajo `radio` para que una escritura también refresque
 * el panel del operador (src/modules/radio usa ['radio', ...]).
 */
export const tv = {
  all: ['radio'] as const,
  grid: (desde: string | null, operador: number | null) => ['radio', 'admin', 'grid', desde, operador] as const,
  programs: ['radio', 'admin', 'programs'] as const,
  program: (id: number) => ['radio', 'admin', 'program', id] as const,
  operators: ['radio', 'admin', 'operators'] as const,
  operator: (id: number) => ['radio', 'admin', 'operator', id] as const,
  hours: (mes: string | null, operador: number | null) => ['radio', 'admin', 'hours', mes, operador] as const,
  payments: (mes: string | null, operador: number | null, programa: number | null) => ['radio', 'admin', 'payments', mes, operador, programa] as const,
  payment: (id: number) => ['radio', 'admin', 'payment', id] as const,
};

export const useGrid = (desde: string | null, operador: number | null) =>
  useQuery({ queryKey: tv.grid(desde, operador), queryFn: () => conurtvApi.grid(desde, operador), placeholderData: keepPreviousData });

export const usePrograms = () => useQuery({ queryKey: tv.programs, queryFn: conurtvApi.programs });

export const useProgram = (id: number, enabled = true) =>
  useQuery({ queryKey: tv.program(id), queryFn: () => conurtvApi.program(id), enabled: enabled && Number.isFinite(id) && id > 0 });

export const useOperators = () => useQuery({ queryKey: tv.operators, queryFn: conurtvApi.operators });

export const useOperator = (id: number, enabled = true) =>
  useQuery({ queryKey: tv.operator(id), queryFn: () => conurtvApi.operator(id), enabled: enabled && Number.isFinite(id) && id > 0 });

export const useHours = (mes: string | null, operador: number | null) =>
  useQuery({ queryKey: tv.hours(mes, operador), queryFn: () => conurtvApi.hours(mes, operador), placeholderData: keepPreviousData });

export const usePayments = (mes: string | null, operador: number | null, programa: number | null) =>
  useQuery({ queryKey: tv.payments(mes, operador, programa), queryFn: () => conurtvApi.payments(mes, operador, programa), placeholderData: keepPreviousData });

export const usePayment = (id: number) => useQuery({ queryKey: tv.payment(id), queryFn: () => conurtvApi.payment(id), enabled: Number.isFinite(id) && id > 0 });
