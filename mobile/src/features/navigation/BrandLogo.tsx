import { Image } from 'react-native';

import { brandLogos } from '@/core/brand/logos';
import { getEnv } from '@/core/config/env';
import { Text } from '@/ui';

const WORDMARK_RATIO = 616 / 168;

/** Logotipo de la marca, teñido. Las marcas sin logo muestran su nombre escrito. */
export function BrandWordmark({ height, color }: { height: number; color: string }) {
  const { brand } = getEnv();
  if (!brandLogos || brand.id !== 'conurbania') {
    return (
      <Text variant="logo" numberOfLines={1} style={{ color, fontSize: height * 0.8, lineHeight: height }}>
        {brand.name}
      </Text>
    );
  }
  return <Image source={brandLogos.wordmark} accessibilityLabel={brand.name} resizeMode="contain" tintColor={color} style={{ height, width: height * WORDMARK_RATIO }} />;
}

/** Emblema grande (login). null si la marca no tiene. */
export function BrandEmblem({ size, color }: { size: number; color: string }) {
  const { brand } = getEnv();
  if (!brandLogos || brand.id !== 'conurbania') return null;
  return <Image testID="brand-emblem" source={brandLogos.emblem} accessibilityLabel={brand.name} resizeMode="contain" tintColor={color} style={{ width: size, height: size }} />;
}
