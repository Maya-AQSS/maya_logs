import { describe, expect, it } from 'vitest';
import {
  deploymentEnvironment,
  deploymentRelease,
  deploymentService,
} from '../../test/deployments';
import { pipelineSteps, safeUrl, summarize } from './pipeline';

const step = (service: ReturnType<typeof deploymentService>, id: string) =>
  pipelineSteps(service).find((s) => s.id === id);

describe('pipelineSteps', () => {
  it('sigue el orden etiqueta, imagen, registry, desarrollo, producción', () => {
    const steps = pipelineSteps(deploymentService());

    expect(steps.map((s) => s.id)).toEqual(['tag', 'image', 'registry', 'dev', 'prod']);
    expect(steps.every((s) => s.status === 'ok' && s.note === null)).toBe(true);
  });

  it('dice que no hay etiqueta, tanto sin versión como con una imagen de main', () => {
    expect(step(deploymentService({ release: null }), 'tag')).toMatchObject({
      status: 'unknown',
      note: 'noTag',
    });
    const fromMain = deploymentService({
      release: deploymentRelease({ version: '0.0.0-main.7.gabcdef0', tag: null }),
    });
    expect(step(fromMain, 'tag')).toMatchObject({ status: 'unknown', note: 'noTag' });
  });

  it('marca la versión publicada que aún no ha llegado a desarrollo', () => {
    const service = deploymentService({
      release: deploymentRelease({ version: '1.1.0', tag: 'v1.1.0' }),
    });

    expect(step(service, 'dev')).toMatchObject({ status: 'ok', value: '1.0.0', note: 'pending' });
    expect(step(service, 'prod')?.note).toBeNull();
  });

  it('marca producción cuando tiene otra versión que desarrollo', () => {
    expect(step(deploymentService({ in_sync: false }), 'prod')?.note).toBe('otherVersion');
  });

  it('un agente que no informa manda sobre los demás avisos', () => {
    const service = deploymentService({ in_sync: false });
    service.environments.prod = deploymentEnvironment({
      stale: true,
      drift: true,
      status: 'unknown',
    });

    expect(step(service, 'prod')).toMatchObject({ status: 'unknown', note: 'stale' });
  });

  it('un entorno sin informe sale como no desplegado', () => {
    const service = deploymentService();
    service.environments.prod = null;

    expect(step(service, 'prod')).toMatchObject({ status: 'unknown', note: 'notDeployed' });
  });
});

describe('safeUrl', () => {
  it('solo deja pasar https', () => {
    expect(safeUrl('https://github.com/x')).toBe('https://github.com/x');
    expect(safeUrl('javascript:alert(1)')).toBeNull();
    expect(safeUrl(null)).toBeNull();
  });
});

describe('summarize', () => {
  it('separa lo que falla, lo que está en marcha y los agentes que no informan', () => {
    const broken = deploymentService({ service: 'maya-dms' });
    broken.environments.dev = deploymentEnvironment({ status: 'failed' });
    const deploying = deploymentService({
      service: 'maya-logs',
      release: deploymentRelease({ image_status: 'running' }),
    });
    const silent = deploymentService();
    silent.environments.prod = deploymentEnvironment({ stale: true, status: 'unknown' });

    const summary = summarize([broken, deploying, silent]);

    expect(summary.failed.map((s) => s.service)).toEqual(['maya-dms']);
    expect(summary.running.map((s) => s.service)).toEqual(['maya-logs']);
    expect(summary.silent).toEqual(['prod']);
  });
});
