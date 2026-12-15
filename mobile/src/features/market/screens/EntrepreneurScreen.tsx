import { useLocalSearchParams, useRouter } from 'expo-router';
import { Linking, RefreshControl, ScrollView, View } from 'react-native';

import { FeatureScreen } from '@/features/access/NoAccess';
import { Badge, Button, Card, PriceDisplay, QueryView, Text, useTheme } from '@/ui';

import { fmtQty } from '../api';
import { useEntrepreneur } from '../hooks';
import { ConsignmentCard } from './ConsignmentsScreen';

/** Ficha del emprendedor: datos, contacto, marca, productos y consignaciones. */
export function EntrepreneurScreen() {
  return (
    <FeatureScreen feature="market">
      <Detail />
    </FeatureScreen>
  );
}

function Detail() {
  const t = useTheme();
  const router = useRouter();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const query = useEntrepreneur(id);

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
    >
      <QueryView query={query} loadingLabel="Cargando emprendedor…">
        {(e) => (
          <>
            <View style={{ gap: t.spacing.xs }}>
              <Text variant="title">{e.business_name}</Text>
              {!e.is_active ? <Badge label="Inactivo" /> : null}
              {e.description ? <Text>{e.description}</Text> : null}
              {e.payment_alias ? <Text tone="muted">Alias de pago: {e.payment_alias}</Text> : null}
              {e.groups.length ? <Text tone="muted">Grupos: {e.groups.map((g) => g.name).join(', ')}</Text> : null}
            </View>
            {e.can.update ? (
              <Button
                label="Editar ficha"
                icon="create-outline"
                variant="secondary"
                onPress={() => router.push({ pathname: '/market/entrepreneurs/[id]/edit', params: { id: String(e.id) } })}
                testID="entrepreneur-edit"
              />
            ) : null}
            {e.contact ? (
              <Card>
                <Text variant="label">Contacto</Text>
                <Text>{e.contact.name}</Text>
                <Text tone="muted">{[e.contact.phone, e.contact.email].filter(Boolean).join(' · ') || 'Sin datos de contacto'}</Text>
                {e.contact.phone ? (
                  <Button label="Escribir por WhatsApp" icon="logo-whatsapp" variant="secondary" onPress={() => void Linking.openURL(`https://wa.me/${e.contact!.phone!.replace(/\D/g, '')}`)} />
                ) : null}
              </Card>
            ) : null}
            {e.brand.tagline || e.brand.colors.length || e.brand.values || e.brand.usage || e.brand.font_primary ? (
              <Card>
                <Text variant="label">Marca</Text>
                {e.brand.tagline ? <Text style={{ fontStyle: 'italic' }}>{e.brand.tagline}</Text> : null}
                {e.brand.colors.length ? (
                  <View style={{ flexDirection: 'row', gap: t.spacing.sm, flexWrap: 'wrap' }}>
                    {e.brand.colors.map((c) => (
                      <View key={c} style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }} accessibilityLabel={`Color ${c}`}>
                        <View style={{ width: 20, height: 20, borderRadius: 4, backgroundColor: c, borderWidth: 1, borderColor: t.colors.border }} />
                        <Text variant="caption">{c}</Text>
                      </View>
                    ))}
                  </View>
                ) : null}
                {e.brand.font_primary || e.brand.font_secondary ? (
                  <Text variant="caption">Tipografías: {[e.brand.font_primary, e.brand.font_secondary].filter(Boolean).join(' / ')}</Text>
                ) : null}
                {e.brand.values ? <Text variant="caption">Valores: {e.brand.values}</Text> : null}
                {e.brand.usage ? <Text variant="caption">Uso: {e.brand.usage}</Text> : null}
              </Card>
            ) : null}

            <Text variant="subtitle">Productos ({e.products.length})</Text>
            {e.products.length ? (
              e.products.map((p) => (
                <Card key={p.id} onPress={() => router.push({ pathname: '/market/products/[id]', params: { id: String(p.id) } })} accessibilityLabel={p.name}>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
                    <Text style={{ fontWeight: '600', flex: 1 }}>{p.name}</Text>
                    <PriceDisplay cents={p.price_cents} />
                  </View>
                  <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
                    <Text variant="caption">
                      Stock {fmtQty(p.stock_quantity)} {p.unit}
                    </Text>
                    {p.is_low ? <Badge label="Stock bajo" tone="warning" /> : null}
                    {!p.is_active ? <Badge label="Inactivo" /> : null}
                  </View>
                </Card>
              ))
            ) : (
              <Text tone="muted">Sin productos cargados.</Text>
            )}

            <Text variant="subtitle">Consignaciones ({e.consignments.length})</Text>
            {e.consignments.length ? (
              e.consignments.map((c) => <ConsignmentCard key={c.id} c={c} onPress={() => router.push({ pathname: '/market/consignments/[id]', params: { id: String(c.id) } })} />)
            ) : (
              <Text tone="muted">Sin consignaciones.</Text>
            )}
          </>
        )}
      </QueryView>
    </ScrollView>
  );
}
