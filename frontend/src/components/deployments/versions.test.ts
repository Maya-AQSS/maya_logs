import { describe, expect, it } from 'vitest';
import {
  deploymentEnvironment,
  deploymentRequest,
  deploymentService,
  deploymentStep,
  deploymentVersion,
} from '../../test/deployments';
import {
  actionOf,
  canDeploy,
  focusStep,
  incoming,
  launchMode,
  permissionOf,
  planChange,
  previousVersion,
  progress,
  promotable,
  safeUrl,
  splitName,
  stepIds,
  stepState,
  versionLabel,
  visibleRequest,
} from './versions';

const running = deploymentStep({ current: true });
const past = deploymentStep({ state: 'past' });
const failed = deploymentStep({ state: 'failed' });

/** main.17 corre en desarrollo, v1.0.0 en producción, main.14 pasó por desarrollo y v0.9.0 por los dos. */
const main17 = deploymentVersion('0.0.0-main.17.g2153ae8', {
  next_version: '1.1.0',
  commit: '2153ae8',
  steps: { dev: running },
});
const v100 = deploymentVersion('1.0.0', { tag: 'v1.0.0', steps: { dev: past, prod: running } });
const main14 = deploymentVersion('0.0.0-main.14.gf848b81', { steps: { dev: past } });
const v090 = deploymentVersion('0.9.0', { tag: 'v0.9.0', steps: { dev: past, prod: past } });
const versions = [main17, v100, main14, v090];

describe('lo que se escribe', () => {
  it('acorta las versiones', () => {
    expect(versionLabel('1.0.0')).toBe('v1.0.0');
    expect(versionLabel('0.0.0-main.17.g2153ae8')).toBe('main.17');
    expect(versionLabel('26.7.0-1@sha256:abc')).toBe('26.7.0-1');
    expect(versionLabel(null)).toBe('-');
  });

  it('separa el nombre de su repositorio', () => {
    expect(splitName('DocuCEED (maya_dms)')).toEqual({ name: 'DocuCEED', repository: 'maya_dms' });
    expect(splitName('Odoo')).toEqual({ name: 'Odoo', repository: null });
  });

  it('solo enlaza a direcciones https', () => {
    expect(safeUrl('https://github.com/x')).toBe('https://github.com/x');
    expect(safeUrl('javascript:alert(1)')).toBeNull();
    expect(safeUrl(null)).toBeNull();
  });
});

describe('los pasos', () => {
  it('van en el orden en que ocurren, y sin etiqueta en lo que no es una aplicación', () => {
    expect(stepIds('app')).toEqual(['commit', 'image', 'registry', 'dev', 'tag', 'prod']);
    expect(stepIds('odoo')).toEqual(['image', 'registry', 'dev', 'prod']);
  });

  it('dan la etiqueta por hecha solo si la hay', () => {
    expect(stepState(v100, 'tag')).toBe('ok');
    expect(stepState(main17, 'tag')).toBe('none');
  });

  it('abren lo que está en marcha antes que lo que ha fallado', () => {
    const broken = deploymentVersion('0.0.0-main.19.gaaaaaaa', { steps: { dev: failed } });
    const building = deploymentVersion('0.0.0-main.20.gbbbbbbb', {
      steps: { image: deploymentStep({ state: 'running' }) },
    });

    expect(focusStep([broken, building])).toEqual({ version: building.version, step: 'image' });
    expect(focusStep([broken, ...versions])).toEqual({ version: broken.version, step: 'dev' });
    expect(focusStep(versions)).toBeNull();
  });

  it('no destacan un fallo antiguo si ya hay algo más nuevo', () => {
    const old = deploymentVersion('0.0.0-main.3.gccccccc', { steps: { dev: failed } });

    expect(focusStep([main17, old])).toBeNull();
  });
});

describe('progress', () => {
  const timing = { elapsed_seconds: 30, expected_seconds: 120, percent: null };

  it('avanza con el tiempo, sin llegar nunca al final', () => {
    expect(progress(timing)).toBe(25);
    expect(progress(timing, 30)).toBe(50);
    expect(progress(timing, 9000)).toBe(95);
  });

  it('usa lo que mide el agente y no inventa nada sin referencia', () => {
    expect(progress({ ...timing, percent: 60 }, 30)).toBe(60);
    expect(progress({ ...timing, expected_seconds: null })).toBeNull();
    expect(progress({ ...timing, elapsed_seconds: null })).toBeNull();
  });
});

describe('a qué se puede cambiar', () => {
  it('desarrollo admite cualquier versión con imagen, menos la que corre', () => {
    expect(canDeploy(main17, 'dev')).toBe(false);
    expect(canDeploy(v100, 'dev')).toBe(true);
    expect(
      canDeploy(deploymentVersion('0.0.0-main.18.gd', { steps: { image: failed } }), 'dev'),
    ).toBe(false);
  });

  it('producción solo admite la que corre en desarrollo o una que ya estuvo', () => {
    expect(canDeploy(main17, 'prod')).toBe(true);
    expect(canDeploy(main14, 'prod')).toBe(false);
    expect(canDeploy(v090, 'prod')).toBe(true);
  });

  it('no ofrece nada en un entorno del que nadie informa, ni lo que ya está de camino', () => {
    expect(canDeploy(deploymentVersion('1.1.0', { steps: { dev: null } }), 'dev')).toBe(false);
    const deploying = deploymentVersion('1.1.0', {
      steps: { dev: running, prod: deploymentStep({ state: 'running' }) },
    });
    expect(canDeploy(deploying, 'prod')).toBe(false);
  });

  it('vuelve a la anterior que sirva en cada entorno', () => {
    expect(previousVersion(versions, 'dev')).toBe(v100);
    expect(previousVersion(versions, 'prod')).toBe(v090);
    expect(previousVersion([main17], 'dev')).toBeNull();
    expect(previousVersion([main14], 'dev')).toBeNull();
  });

  it('propone publicar lo que va por delante en desarrollo', () => {
    expect(promotable(versions)).toBe(main17);
    expect(promotable([{ ...v100, steps: { ...v100.steps, dev: running } }])).toBeNull();
    const behind = { ...v090, steps: { ...v090.steps, dev: running } };
    expect(promotable([v100, behind])).toBeNull();
  });
});

describe('incoming', () => {
  it('dice por qué paso va lo que llega a desarrollo', () => {
    const building = deploymentVersion('0.0.0-main.18.gbbbbbbb', {
      steps: {
        image: deploymentStep({ state: 'running' }),
        registry: deploymentStep({ state: 'waiting' }),
        dev: deploymentStep({ state: 'waiting' }),
      },
    });

    expect(incoming([building, ...versions], 'dev')).toEqual({ version: building, step: 'image' });
    expect(incoming([building, ...versions], 'prod')).toBeNull();
    expect(incoming(versions, 'dev')).toBeNull();
  });
});

describe('planChange', () => {
  const service = deploymentService();

  it('etiqueta antes de publicar y rellena los comandos', () => {
    expect(planChange(service, versions, main17, 'prod')).toMatchObject({
      needsTag: true,
      goesBack: false,
      tag: 'v1.1.0',
      commands: 'etiquetar v1.1.0 2153ae8\n\ndesplegar 1.1.0',
    });
  });

  it('deja un hueco visible si no se sabe qué número toca', () => {
    const plan = planChange(service, versions, { ...main17, next_version: null }, 'prod');

    expect(plan.tag).toBeNull();
    expect(plan.commands).toContain('desplegar X.Y.Z');
  });

  it('al volver atrás solo despliega', () => {
    expect(planChange(service, versions, v090, 'prod')).toMatchObject({
      needsTag: false,
      goesBack: true,
      commands: 'desplegar 0.9.0',
    });
    expect(planChange(service, versions, main14, 'dev').commands).toBe(
      'desplegar 0.0.0-main.14.gf848b81',
    );
  });

  it('no da comandos de lo que se cambia desde IaC', () => {
    const odoo = deploymentService({
      environments: { dev: deploymentEnvironment({ commands: null }), prod: null },
    });

    expect(planChange(odoo, versions, v100, 'dev').commands).toBeNull();
  });
});

describe('lanzar un cambio desde aquí', () => {
  const service = (changes: 'real' | 'rehearsal' | null) =>
    deploymentService({
      environments: {
        dev: deploymentEnvironment({ changes }),
        prod: deploymentEnvironment({ changes }),
      },
    });
  const plan = (version: typeof v100, environment: 'dev' | 'prod') =>
    planChange(service('real'), versions, version, environment);

  it('solo si el servidor lo admite', () => {
    expect(launchMode(service(null), plan(v100, 'dev'))).toBeNull();
    expect(launchMode(service('real'), plan(v100, 'dev'))).toBe('real');
  });

  it('sube a producción lo que aún no tiene etiqueta si se sabe cuál le toca', () => {
    const unknown = { ...main17, next_version: null };

    expect(launchMode(service('real'), plan(main17, 'prod'))).toBe('real');
    expect(launchMode(service('real'), plan(unknown, 'prod'))).toBeNull();
    expect(launchMode(service('rehearsal'), plan(unknown, 'prod'))).toBe('rehearsal');
    expect(launchMode(service('rehearsal'), plan(main17, 'prod'))).toBe('rehearsal');
    expect(launchMode(service('real'), plan(v090, 'prod'))).toBe('real');
  });

  it('pide un permiso para subir y otro para volver atrás', () => {
    expect(permissionOf(actionOf(plan(main17, 'prod')))).toBe('deployments.promote');
    expect(permissionOf(actionOf(plan(v090, 'prod')))).toBe('deployments.rollback');
  });

  it('enseña el último mientras está en marcha y una hora más', () => {
    const now = Date.parse('2026-12-22T12:00:00Z');
    const at = (finished_at: string | null) =>
      deploymentRequest({ status: finished_at ? 'done' : 'running', finished_at });

    expect(visibleRequest([], now)).toBeNull();
    expect(visibleRequest([at(null)], now)).not.toBeNull();
    expect(visibleRequest([at('2026-12-22T11:30:00Z')], now)).not.toBeNull();
    expect(visibleRequest([at('2026-12-22T10:30:00Z'), at(null)], now)).toBeNull();
  });
});
