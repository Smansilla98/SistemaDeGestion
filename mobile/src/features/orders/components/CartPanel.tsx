import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { Pressable, View } from 'react-native';

import { EmptyState, Input, PriceDisplay, Stepper, Text, useTheme } from '@/ui';

import { type CartAction, type CartItem, cartTotal } from '../cart';

/** Líneas del pedido en armado: cantidad, observación por línea y total. */
export function CartPanel({ items, dispatch }: { items: CartItem[]; dispatch: (a: CartAction) => void }) {
  const t = useTheme();
  const [noteOpen, setNoteOpen] = useState<string | null>(null);
  if (items.length === 0) return <EmptyState title="Pedido vacío" message="Tocá productos para agregarlos." icon="cart-outline" />;
  return (
    <View style={{ gap: t.spacing.sm }}>
      {items.map((i) => (
        <View key={i.key} testID={`cart-${i.key}`} style={{ gap: t.spacing.xs, paddingVertical: t.spacing.xs, borderBottomWidth: 1, borderBottomColor: t.colors.border }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
            <View style={{ flex: 1 }}>
              <Text style={{ fontWeight: '600' }}>{i.name}</Text>
              <PriceDisplay cents={i.unitPrice * i.quantity} variant="caption" />
            </View>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel={`Observación para ${i.name}`}
              hitSlop={8}
              onPress={() => setNoteOpen(noteOpen === i.key ? null : i.key)}
              style={{ padding: t.spacing.xs }}
            >
              <Ionicons name={i.observations ? 'chatbubble' : 'chatbubble-outline'} size={22} color={t.colors.primary} />
            </Pressable>
            <Stepper value={i.quantity} min={0} onChange={(q) => dispatch({ type: 'qty', key: i.key, quantity: q })} label={i.name} testID={`cart-qty-${i.key}`} />
          </View>
          {noteOpen === i.key || i.observations ? (
            <Input
              label="Observación"
              placeholder="Sin sal, bien cocido…"
              value={i.observations ?? ''}
              maxLength={500}
              onChangeText={(v) => dispatch({ type: 'note', key: i.key, observations: v })}
            />
          ) : null}
        </View>
      ))}
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
        <Text variant="subtitle">Total</Text>
        <PriceDisplay cents={cartTotal(items)} variant="title" />
      </View>
    </View>
  );
}
