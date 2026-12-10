import { useRef, useState } from 'react';
import { type TextInput, View } from 'react-native';

import { isApiError } from '@/services/api/errors';
import { Button, Input, Text, useTheme } from '@/ui';

import { type LoginForm as LoginValues, loginFormSchema } from '../schemas/auth';

type FieldErrors = Partial<Record<keyof LoginValues, string>>;

/** Mensaje para el usuario según el error de login (API_CONTRACTS §1.1). */
export function loginErrorMessage(error: unknown): string {
  if (!isApiError(error)) return 'No se pudo iniciar sesión. Reintentá.';
  switch (error.code) {
    case 'INVALID_CREDENTIALS':
    case 'USER_NOT_FOUND':
      return 'Usuario o contraseña incorrectos.';
    case 'ACCOUNT_DISABLED':
      return 'Tu cuenta está desactivada. Hablá con la administración.';
    default:
      return error.message;
  }
}

export function LoginFormView({
  onSubmit,
  submitting,
  notice,
}: {
  onSubmit: (values: LoginValues) => Promise<void>;
  submitting: boolean;
  /** Aviso previo (p. ej. "Tu sesión venció"). */
  notice?: string | null;
}) {
  const t = useTheme();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [formError, setFormError] = useState<string | null>(null);
  const passwordRef = useRef<TextInput>(null);

  const submit = async () => {
    if (submitting) return;
    setFormError(null);
    const parsed = loginFormSchema.safeParse({ username, password });
    if (!parsed.success) {
      const errs: FieldErrors = {};
      for (const issue of parsed.error.issues) {
        const key = issue.path[0] as keyof LoginValues;
        errs[key] ??= issue.message;
      }
      setFieldErrors(errs);
      return;
    }
    setFieldErrors({});
    try {
      await onSubmit(parsed.data);
    } catch (error) {
      if (isApiError(error) && error.kind === 'validation') {
        setFieldErrors({ username: error.fieldError('username'), password: error.fieldError('password') });
      }
      setFormError(loginErrorMessage(error));
    }
  };

  return (
    <View style={{ gap: t.spacing.lg }}>
      {notice ? (
        <View style={{ backgroundColor: t.colors.warningBg, borderRadius: t.radius.md, padding: t.spacing.md }}>
          <Text style={{ color: t.colors.warning }}>{notice}</Text>
        </View>
      ) : null}
      <Input
        testID="login-username"
        label="Usuario"
        value={username}
        onChangeText={setUsername}
        autoCapitalize="none"
        autoCorrect={false}
        autoComplete="username"
        textContentType="username"
        returnKeyType="next"
        onSubmitEditing={() => passwordRef.current?.focus()}
        error={fieldErrors.username}
        editable={!submitting}
      />
      <Input
        ref={passwordRef}
        testID="login-password"
        label="Contraseña"
        value={password}
        onChangeText={setPassword}
        secureTextEntry={!showPassword}
        autoCapitalize="none"
        autoComplete="password"
        textContentType="password"
        returnKeyType="go"
        onSubmitEditing={submit}
        error={fieldErrors.password}
        editable={!submitting}
      />
      <Button
        label={showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'}
        variant="ghost"
        icon={showPassword ? 'eye-off-outline' : 'eye-outline'}
        onPress={() => setShowPassword((v) => !v)}
        style={{ alignSelf: 'flex-start' }}
      />
      {formError ? (
        <Text testID="login-error" tone="danger" accessibilityRole="alert">
          {formError}
        </Text>
      ) : null}
      <Button testID="login-submit" label="Ingresar" onPress={submit} loading={submitting} fullWidth />
    </View>
  );
}
