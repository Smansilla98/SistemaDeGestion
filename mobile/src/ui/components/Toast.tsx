import { createContext, type ReactNode, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { AccessibilityInfo, Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useTheme } from '../theme/ThemeProvider';
import { Text } from './Text';

export type ToastTone = 'info' | 'success' | 'warning' | 'danger';
type ToastItem = { id: number; message: string; tone: ToastTone };

type ToastApi = { show: (message: string, tone?: ToastTone) => void };

const ToastContext = createContext<ToastApi | null>(null);

const DURATION_MS = 3500;

export function ToastProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<ToastItem[]>([]);
  const nextId = useRef(1);
  const timers = useRef(new Map<number, ReturnType<typeof setTimeout>>());

  const dismiss = useCallback((id: number) => {
    setItems((prev) => prev.filter((i) => i.id !== id));
    const timer = timers.current.get(id);
    if (timer) clearTimeout(timer);
    timers.current.delete(id);
  }, []);

  const show = useCallback(
    (message: string, tone: ToastTone = 'info') => {
      const id = nextId.current++;
      setItems((prev) => [...prev.slice(-2), { id, message, tone }]);
      timers.current.set(id, setTimeout(() => dismiss(id), DURATION_MS));
      AccessibilityInfo.announceForAccessibility(message);
    },
    [dismiss],
  );

  useEffect(() => {
    const map = timers.current;
    return () => map.forEach((t) => clearTimeout(t));
  }, []);

  const api = useMemo(() => ({ show }), [show]);

  return (
    <ToastContext.Provider value={api}>
      {children}
      <ToastHost items={items} onDismiss={dismiss} />
    </ToastContext.Provider>
  );
}

function ToastHost({ items, onDismiss }: { items: ToastItem[]; onDismiss: (id: number) => void }) {
  const t = useTheme();
  const insets = useSafeAreaInsets();
  if (items.length === 0) return null;
  return (
    <View
      pointerEvents="box-none"
      style={{ position: 'absolute', left: 0, right: 0, bottom: insets.bottom + t.spacing.lg, alignItems: 'center', gap: t.spacing.sm }}
    >
      {items.map((item) => {
        const c = {
          info: { bg: t.colors.infoBg, fg: t.colors.info },
          success: { bg: t.colors.successBg, fg: t.colors.success },
          warning: { bg: t.colors.warningBg, fg: t.colors.warning },
          danger: { bg: t.colors.dangerBg, fg: t.colors.danger },
        }[item.tone];
        return (
          <Pressable
            key={item.id}
            accessibilityRole="alert"
            accessibilityHint="Tocá para cerrar"
            onPress={() => onDismiss(item.id)}
            style={{
              maxWidth: 520,
              marginHorizontal: t.spacing.lg,
              backgroundColor: c.bg,
              borderRadius: t.radius.md,
              paddingVertical: t.spacing.md,
              paddingHorizontal: t.spacing.lg,
              borderWidth: 1,
              borderColor: c.fg,
            }}
          >
            <Text style={{ color: c.fg }}>{item.message}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

export function useToast(): ToastApi {
  const ctx = useContext(ToastContext);
  if (!ctx) throw new Error('useToast fuera de ToastProvider');
  return ctx;
}
