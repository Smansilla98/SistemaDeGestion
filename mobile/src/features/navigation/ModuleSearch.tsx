import { type Href, useRouter } from 'expo-router';
import { type ComponentProps, useState } from 'react';
import type { Ionicons } from '@expo/vector-icons';
import { KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Button, EmptyState, Input, ListRow, useTheme } from '@/ui';

import { type DrawerGroup, searchItems } from './navConfig';

/** Buscador de módulos: solo lista los que el usuario puede abrir. */
export function ModuleSearch({ visible, onClose, groups }: { visible: boolean; onClose: () => void; groups: DrawerGroup[] }) {
  const t = useTheme();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const [text, setText] = useState('');
  const results = searchItems(groups, text);
  const close = () => {
    setText('');
    onClose();
  };
  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={close} statusBarTranslucent navigationBarTranslucent>
      <Pressable accessibilityRole="button" accessibilityLabel="Cerrar búsqueda" onPress={close} style={[StyleSheet.absoluteFill, { backgroundColor: t.colors.overlay }]} />
      <KeyboardAvoidingView pointerEvents="box-none" behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={{ flex: 1, paddingTop: insets.top + 56, paddingHorizontal: 16, paddingBottom: insets.bottom + 16 }}>
        <View accessibilityViewIsModal style={{ flexShrink: 1, width: '100%', maxWidth: 520, alignSelf: 'center', backgroundColor: t.colors.surface, borderRadius: t.radius.xl, padding: 16, gap: 8 }}>
          <Input label="Buscar módulo" value={text} onChangeText={setText} placeholder="Mesas, stock, talleres…" autoFocus autoCorrect={false} testID="module-search" />
          <ScrollView keyboardShouldPersistTaps="handled" style={{ flexShrink: 1 }}>
            {results.map((i, idx) => (
              <ListRow
                key={i.key}
                testID={`search-${i.key}`}
                icon={i.icon as ComponentProps<typeof Ionicons>['name']}
                title={i.label}
                subtitle={i.description}
                divider={idx < results.length - 1}
                onPress={() => {
                  close();
                  router.push({ pathname: i.route, params: i.params } as Href);
                }}
              />
            ))}
            {results.length === 0 ? <EmptyState compact title="Sin resultados" message="Probá con otro nombre." /> : null}
          </ScrollView>
          <Button label="Cerrar" variant="ghost" onPress={close} />
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}
