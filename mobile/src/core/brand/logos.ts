import type { ImageSourcePropType } from 'react-native';

export type BrandLogos = { wordmark: ImageSourcePropType; emblem: ImageSourcePropType };

/**
 * Logos de Conurbania (los mismos de la web: `public/logo.png` y el emblema de `public/icons`), en blanco
 * para teñirlos. En las otras variantes `metro.config.js` reemplaza este archivo por `logos.none.ts`:
 * el bundle de un cliente no lleva los logos de otro.
 */
export const brandLogos: BrandLogos | null = {
  wordmark: require('../../../assets/brands/conurbania/wordmark.png'),
  emblem: require('../../../assets/brands/conurbania/emblem.png'),
};
