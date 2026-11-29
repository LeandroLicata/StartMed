import { test, expect } from '@playwright/test';
import { codigoTotp, SECRETO_DEMO } from './helpers/auth.js';

test.describe('StartMed - Flujos Críticos End-to-End', () => {

  test('1. Login de staff (Anestesista) y control de acceso 403', async ({ page }) => {
    await page.goto('/login');

    await page.fill('#nombreUsuario', 'ramos');
    await page.fill('#password', 'demo1234');
    // Por nombre: el panel demo del login agrega un botón «Entrar» por cuenta.
    await page.getByRole('button', { name: 'Ingresar' }).click();

    // ramos es cuenta demo: con la contraseña sola no entra, pide el código.
    await expect(page).toHaveURL(/\/login\/codigo$/);
    await page.goto('/anestesista');
    await expect(page).toHaveURL(/\/login$/);

    // El paso pendiente sigue en la sesión: se vuelve al código sin repetir la contraseña.
    await page.goto('/login/codigo');
    await page.fill('input[name="codigo"]', codigoTotp(SECRETO_DEMO));
    await page.click('button[type="submit"]');

    await expect(page).toHaveURL(/\/anestesista/);
    await expect(page.locator('body')).toContainText('Ramos');

    const response = await page.goto('/admin/usuarios');
    expect(response.status()).toBe(403);
  });

  test('2. Portal del Paciente: acceso local y pestañas de cirugía', async ({ page }) => {
    await page.goto('/portal/entrar-local');
    await expect(page).toHaveURL(/\/portal/);
    await expect(page.locator('body')).toContainText(/García/i);

    const verCirugia = page.locator('a[href*="/portal/cirugias/"]').first();
    await expect(verCirugia).toBeVisible();
    await verCirugia.click();

    await expect(page.locator('body')).toContainText(/Resumen/i);
    await expect(page.locator('body')).toContainText(/Preanestésica/i);
  });

});
