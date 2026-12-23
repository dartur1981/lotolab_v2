import os
import sys
import time
from zoneinfo import ZoneInfo

os.environ["TZ"] = "America/Recife"
if hasattr(time, "tzset"):
    time.tzset()

RECIFE_TZ = ZoneInfo("America/Recife")

_current_dir = os.path.dirname(os.path.abspath(__file__))
_parent_dir = os.path.dirname(_current_dir)
if _current_dir not in sys.path:
    sys.path.insert(0, _current_dir)
if _parent_dir not in sys.path:
    sys.path.insert(1, _parent_dir)

import datetime
import pandas as pd
from fastapi import FastAPI, Depends, HTTPException, BackgroundTasks
from pydantic import BaseModel
from sqlalchemy.orm import Session
from sqlalchemy.dialects.mysql import insert
import math
import json

from lotofacil.database import engine, engine_app, get_db, Base, init_databases
from lotofacil import models
from lotofacil.calculadora_ciclos import calcular_ciclos_lotofacil, Concurso as ConcursoCalc
from lotofacil.calculadora_combinacoes import processar_combinacoes_background, log_msg
from lotofacil.analisador_tendencias import analisar_tendencias
from lotofacil.gerador_fechamentos import gerar_jogos_fechamento
from lotofacil.analisador_estrategias import sincronizar_estatisticas_avancadas

try:
    init_databases()
    Base.metadata.create_all(bind=engine)
    print("Tabelas do Python verificadas/criadas com sucesso!")
except Exception as e:
    print(f"Aviso: Banco de dados ainda não disponível na inicialização ({e}). A API continuará rodando.")

app = FastAPI(title="Lotolab Python API", version="1.0.0")

try:
    from megasena.router import router as megasena_router
    app.include_router(megasena_router)
    print("Router da Mega-Sena registrado com sucesso!")
except Exception as e:
    print(f"Aviso ao carregar router da Mega-Sena: {e}")

try:
    from quina.router import router as quina_router
    app.include_router(quina_router)
    print("Router da Quina registrado com sucesso!")
except Exception as e:
    print(f"Aviso ao carregar router da Quina: {e}")

@app.get("/")
@app.get("/health")
def api_health():
    return {"status": "ok", "service": "lotolab-python-api", "version": "1.0.0"}

@app.get("/setup-tables")
@app.post("/setup-tables")
def setup_tables():
    """Endpoint para forçar a criação/atualização de todas as tabelas analíticas no banco"""
    try:
        init_databases()
        Base.metadata.create_all(bind=engine)
        from sqlalchemy import inspect
        tables = inspect(engine).get_table_names()
        return {"status": "success", "message": "Tabelas criadas/verificadas com sucesso", "tables": tables}
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))

class ImportRequest(BaseModel):
    path: str

class GerarFechamentoRequest(BaseModel):
    bolao_id: int
    fechamento_id: int
    quantidade_jogos: int
    dezenas: list[int]

PRIMOS = {2, 3, 5, 7, 11, 13, 17, 19, 23}
FIBONACCI = {1, 2, 3, 5, 8, 13, 21}
MOLDURA = {1, 2, 3, 4, 5, 6, 10, 11, 15, 16, 20, 21, 22, 23, 24, 25}
MIOLO = {7, 8, 9, 12, 13, 14, 17, 18, 19}

def calc_linha(n):
    return (n - 1) // 5 + 1

def calc_coluna(n):
    return (n - 1) % 5 + 1

def resolve_data_path(file_path: str) -> str:
    """Resolve caminhos de arquivos compartilhados entre os containers Docker"""
    import unicodedata

    def strip_accents(s: str) -> str:
        return ''.join(c for c in unicodedata.normalize('NFD', s) if unicodedata.category(c) != 'Mn').lower()

    # 1. Se existir exatamente como passado
    if os.path.exists(file_path):
        return file_path

    # 2. Normaliza caminhos como /var/www/html/../data/historicos -> /var/www/data/historicos
    norm = os.path.normpath(file_path).replace("\\", "/")
    if os.path.exists(norm):
        return norm

    # 3. Mapeamentos entre /var/www/data e /data
    if norm.startswith("/var/www/data"):
        alt = norm.replace("/var/www/data", "/data", 1)
        if os.path.exists(alt):
            return alt
    elif norm.startswith("/data"):
        alt = norm.replace("/data", "/var/www/data", 1)
        if os.path.exists(alt):
            return alt

    clean_name = os.path.basename(file_path)
    clean_no_accents = strip_accents(clean_name)
    base_dir = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

    # 4. Candidatos diretos
    candidates = [
        os.path.join("/data", clean_name),
        os.path.join("/data/historicos", clean_name),
        os.path.join("/var/www/data", clean_name),
        os.path.join("/var/www/data/historicos", clean_name),
        os.path.join(base_dir, "data", clean_name),
        os.path.join(base_dir, "data", "historicos", clean_name),
    ]
    for candidate in candidates:
        if os.path.exists(candidate):
            return candidate

    # 5. Busca insensível a acentos / maiúsculas (ex: Lotofácil.xlsx vs Lotofacil.xlsx)
    search_dirs = [
        "/data/historicos",
        "/data",
        "/var/www/data/historicos",
        "/var/www/data",
        os.path.join(base_dir, "data", "historicos"),
        os.path.join(base_dir, "data"),
    ]
    for sdir in search_dirs:
        if os.path.isdir(sdir):
            for entry in os.listdir(sdir):
                if strip_accents(entry) == clean_no_accents:
                    candidate = os.path.join(sdir, entry)
                    if os.path.exists(candidate):
                        return candidate

    # 6. Fallback final: pega a planilha mais recente na pasta historicos
    for sdir in ["/data/historicos", "/var/www/data/historicos", os.path.join(base_dir, "data", "historicos")]:
        if os.path.isdir(sdir):
            files = [
                os.path.join(sdir, f) for f in os.listdir(sdir)
                if f.lower().endswith(('.xlsx', '.xls', '.csv')) and not f.startswith('~$')
            ]
            if files:
                files.sort(key=lambda x: os.path.getmtime(x), reverse=True)
                return files[0]

    return norm if os.path.exists(norm) else file_path

def processar_importacao_completa_background(req_path: str, log_filepath: str):
    from lotofacil.database import SessionLocal
    db = SessionLocal()
    
    def add_log(msg):
        log_msg(log_filepath, msg)
        
    try:
        resolved_path = resolve_data_path(req_path)
        add_log(f"Iniciando importação do arquivo em background: {resolved_path}")

        if not os.path.exists(resolved_path):
            add_log(f"Erro: Arquivo não encontrado (recebido: {req_path}, resolvido: {resolved_path}).")
            return

        try:
            add_log("Lendo arquivo com Pandas...")
            if resolved_path.endswith('.csv'):
                df = pd.read_csv(resolved_path)
            else:
                df = pd.read_excel(resolved_path)
        except Exception as e:
            add_log(f"Erro ao ler arquivo: {str(e)}")
            return

        add_log("Validando colunas do arquivo...")
        required_cols = ['Concurso', 'Data Sorteio'] + [f'Bola{i}' for i in range(1, 16)]
        for c in required_cols:
            if c not in df.columns:
                add_log(f"Erro: Coluna {c} faltando no arquivo.")
                return

        df['Data Sorteio'] = pd.to_datetime(df['Data Sorteio'], format='%d/%m/%Y', errors='coerce')
        
        resultados_data = []
        features_data = []

        add_log(f"Iterando e calculando features de {len(df)} registros...")
        for _, row in df.iterrows():
            concurso = row['Concurso']
            if pd.isna(concurso) or math.isnan(concurso):
                continue
                
            concurso = int(concurso)
            
            # Read the 15 balls
            bolas = []
            for i in range(1, 16):
                val = row[f'Bola{i}']
                bolas.append(int(val))

            # Build Resultado dict
            res_dict = {
                'concurso': concurso,
                'data_sorteio': row['Data Sorteio'].date() if not pd.isna(row['Data Sorteio']) else None,
            }
            for i, b in enumerate(bolas, 1):
                res_dict[f'bola_{i}'] = b
                
            resultados_data.append(res_dict)

            # Calculate Features
            pares = sum(1 for b in bolas if b % 2 == 0)
            impares = 15 - pares
            primos = sum(1 for b in bolas if b in PRIMOS)
            fibonacci = sum(1 for b in bolas if b in FIBONACCI)
            moldura = sum(1 for b in bolas if b in MOLDURA)
            miolo = sum(1 for b in bolas if b in MIOLO)
            soma = sum(bolas)
            
            linhas_count = {1:0, 2:0, 3:0, 4:0, 5:0}
            colunas_count = {1:0, 2:0, 3:0, 4:0, 5:0}
            
            for b in bolas:
                linhas_count[calc_linha(b)] += 1
                colunas_count[calc_coluna(b)] += 1
                
            feat_dict = {
                'concurso': concurso,
                'pares': pares,
                'impares': impares,
                'primos': primos,
                'fibonacci': fibonacci,
                'moldura': moldura,
                'miolo': miolo,
                'soma': soma,
                'linha_1': linhas_count[1],
                'linha_2': linhas_count[2],
                'linha_3': linhas_count[3],
                'linha_4': linhas_count[4],
                'linha_5': linhas_count[5],
                'coluna_1': colunas_count[1],
                'coluna_2': colunas_count[2],
                'coluna_3': colunas_count[3],
                'coluna_4': colunas_count[4],
                'coluna_5': colunas_count[5],
            }
            features_data.append(feat_dict)

        if resultados_data:
            add_log("Salvando dados extraídos no banco de dados analítico...")
            # Bulk upsert resultados
            stmt_res = insert(models.ResultadoLotofacil).values(resultados_data)
            update_dict_res = {c.name: c for c in stmt_res.inserted if c.name != 'concurso'}
            if update_dict_res:
                stmt_res = stmt_res.on_duplicate_key_update(**update_dict_res)
            else:
                stmt_res = stmt_res.prefix_with('IGNORE')
            db.execute(stmt_res)
            
            # Bulk upsert features
            stmt_feat = insert(models.FeaturesLotofacil).values(features_data)
            update_dict_feat = {c.name: c for c in stmt_feat.inserted if c.name != 'concurso'}
            if update_dict_feat:
                stmt_feat = stmt_feat.on_duplicate_key_update(**update_dict_feat)
            else:
                stmt_feat = stmt_feat.prefix_with('IGNORE')
            db.execute(stmt_feat)

            db.commit()
            add_log("Transação finalizada com sucesso.")

        add_log("Iniciando cálculo de ciclos da Lotofácil com todo o histórico real...")
        
        # Busca todo o histórico real do banco para calcular os ciclos corretamente (exclui 9999)
        resultados_reais = db.query(models.ResultadoLotofacil).filter(models.ResultadoLotofacil.concurso != 9999).order_by(models.ResultadoLotofacil.concurso.asc()).all()
        
        # Busca se há um concurso 9999 cadastrado para simulação
        registro_simulacao = db.query(models.ResultadoLotofacil).filter(models.ResultadoLotofacil.concurso == 9999).first()
        sorteio_simulacao = None
        if registro_simulacao:
            sorteio_simulacao = [
                registro_simulacao.bola_1, registro_simulacao.bola_2, registro_simulacao.bola_3,
                registro_simulacao.bola_4, registro_simulacao.bola_5, registro_simulacao.bola_6,
                registro_simulacao.bola_7, registro_simulacao.bola_8, registro_simulacao.bola_9,
                registro_simulacao.bola_10, registro_simulacao.bola_11, registro_simulacao.bola_12,
                registro_simulacao.bola_13, registro_simulacao.bola_14, registro_simulacao.bola_15
            ]
            add_log(f"Concurso de simulação 9999 identificado: {sorteio_simulacao}")
        else:
            add_log("Nenhum concurso 9999 encontrado. A simulação usará o último sorteio real como referência.")
        
        concursos_calc = []
        for r in resultados_reais:
            dezenas = [
                r.bola_1, r.bola_2, r.bola_3, r.bola_4, r.bola_5,
                r.bola_6, r.bola_7, r.bola_8, r.bola_9, r.bola_10,
                r.bola_11, r.bola_12, r.bola_13, r.bola_14, r.bola_15
            ]
            concursos_calc.append(ConcursoCalc(numero=r.concurso, dezenas=dezenas))
            
        relatorio_ciclos = calcular_ciclos_lotofacil(concursos_calc)
        
        # Prepara os dados para salvar no banco
        ciclos_db_data = []
        
        for c in relatorio_ciclos.ciclos_fechados:
            ciclos_db_data.append({
                "numero_ciclo": c.numero_ciclo,
                "concurso_inicial": c.concurso_inicial,
                "concurso_final": c.concurso_final,
                "duracao": c.duracao,
                "status": "FECHADO",
                "json_matriz": json.dumps(c.json_matriz)
            })
            
        ciclos_db_data.append({
            "numero_ciclo": relatorio_ciclos.ciclo_atual.numero_ciclo,
            "concurso_inicial": relatorio_ciclos.ciclo_atual.concurso_inicial,
            "concurso_final": None,
            "duracao": relatorio_ciclos.ciclo_atual.concursos_transcorridos,
            "status": "ABERTO",
            "json_matriz": json.dumps(relatorio_ciclos.ciclo_atual.json_matriz)
        })
        
        # Salva os ciclos no banco usando upsert
        stmt_ciclos = insert(models.CicloLotofacil).values(ciclos_db_data)
        update_dict_ciclos = {c.name: c for c in stmt_ciclos.inserted if c.name != 'numero_ciclo'}
        if update_dict_ciclos:
            stmt_ciclos = stmt_ciclos.on_duplicate_key_update(**update_dict_ciclos)
        else:
            stmt_ciclos = stmt_ciclos.prefix_with('IGNORE')
        db.execute(stmt_ciclos)
        db.commit()
        
        add_log(f"Cálculo de ciclos concluído. {len(relatorio_ciclos.ciclos_fechados)} ciclos fechados registrados e 1 ciclo aberto (Ciclo {relatorio_ciclos.ciclo_atual.numero_ciclo}).")
        add_log(f"Importação inicial concluída. {len(resultados_data)} resultados extraídos.")

        # Disparar calculo de tendencias
        add_log("Iniciando cálculo de tendências das dezenas (Quentes, Frias e Ciclos)...")
        analisar_tendencias(log_filepath, db)

        # Disparar calculo de combinacoes
        draws_history = []
        for r in resultados_reais:
            d = [r.bola_1, r.bola_2, r.bola_3, r.bola_4, r.bola_5,
                 r.bola_6, r.bola_7, r.bola_8, r.bola_9, r.bola_10,
                 r.bola_11, r.bola_12, r.bola_13, r.bola_14, r.bola_15]
            draws_history.append(d)
            
        processar_combinacoes_background(log_filepath, engine, draws_history, sorteio_simulacao=sorteio_simulacao)

    except Exception as e:
        add_log(f"Erro fatal durante o processamento em background: {str(e)}")
    finally:
        db.close()


@app.post("/importar-historico")
def importar_historico(req: ImportRequest, background_tasks: BackgroundTasks):
    logs_dir = os.getenv("LOGS_DIR", "/logs" if os.path.exists("/logs") else "/var/www/logs")
    if not os.path.exists(logs_dir):
        base_dir = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
        logs_dir = os.path.join(base_dir, "logs")
    os.makedirs(logs_dir, exist_ok=True)
    
    # Limpa logs antigos
    for filename in os.listdir(logs_dir):
        file_path = os.path.join(logs_dir, filename)
        try:
            if os.path.isfile(file_path):
                os.remove(file_path)
        except Exception:
            pass

    log_filename = f"importacao_lotofacil_{datetime.datetime.now().strftime('%Y%m%d_%H%M%S')}.txt"
    log_filepath = os.path.join(logs_dir, log_filename)
    
    # Garante arquivo vazio
    with open(log_filepath, "w", encoding="utf-8") as f:
        f.write("")
        
    log_msg(log_filepath, "Requisição recebida. Encaminhando todo o processo para background...")

    # Envia TUDO pro background
    background_tasks.add_task(processar_importacao_completa_background, req.path, log_filepath)

    return {
        "status": "ok", 
        "message": "Processamento assíncrono disparado com sucesso.",
        "log_file": log_filename
    }

@app.post("/gerar-fechamento")
def endpoint_gerar_fechamento(req: GerarFechamentoRequest, db: Session = Depends(get_db)):
    try:
        resultado = gerar_jogos_fechamento(
            db=db,
            engine=engine,
            engine_app=engine_app,
            bolao_id=req.bolao_id,
            fechamento_id=req.fechamento_id,
            quantidade_jogos=req.quantidade_jogos,
            dezenas_pool=req.dezenas
        )
        if resultado.get("status") == "error":
            raise HTTPException(status_code=400, detail=resultado["message"])
            
        return resultado
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))

class GerarFechamentoEstrategiaRequest(BaseModel):
    estrategia_fechamento_id: int
    quantidade_jogos: int
    dezenas: list[int]

from lotofacil.gerador_fechamentos import gerar_jogos_estrategia

@app.post("/gerar-fechamento-estrategia")
def endpoint_gerar_fechamento_estrategia(req: GerarFechamentoEstrategiaRequest, db: Session = Depends(get_db)):
    try:
        resultado = gerar_jogos_estrategia(
            db=db,
            engine_app=engine_app,
            fechamento_id=req.estrategia_fechamento_id,
            quantidade_jogos=req.quantidade_jogos,
            dezenas_pool=req.dezenas
        )
        if resultado.get("status") == "error":
            raise HTTPException(status_code=400, detail=resultado["message"])
            
        return resultado
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))

@app.post("/atualizar-estrategias")
def endpoint_atualizar_estrategias(db: Session = Depends(get_db)):
    try:
        return sincronizar_estatisticas_avancadas(db, engine)
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))

from lotofacil.treinador_ml import treinar_modelo_rf
from lotofacil.preditor_ml import prever_proximo_sorteio

@app.post("/treinar-modelo")
def api_treinar_modelo(db: Session = Depends(get_db)):
    try:
        resultado = treinar_modelo_rf(db)
        if resultado["status"] == "error":
            raise HTTPException(status_code=400, detail=resultado["message"])
        return resultado
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))

@app.get("/prever-sorteio")
def api_prever_sorteio(db: Session = Depends(get_db)):
    try:
        resultado = prever_proximo_sorteio(db)
        if resultado["status"] == "error":
            raise HTTPException(status_code=400, detail=resultado["message"])
        return resultado
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))

class BotLancarRequest(BaseModel):
    jogos: list[list[int]]
    ids: list[int] = []
    model_type: str = "lotofacil"
    jogos_esperados_carrinho: list[list[int]] = []

class BotConciliarRequest(BaseModel):
    jogos: list[list[int]]
    lidos: list[list[int]]

class AdbPairRequest(BaseModel):
    ip: str
    porta: str
    codigo: str

class AdbConnectRequest(BaseModel):
    ip: str
    porta: str

class AdbSerialRequest(BaseModel):
    serial: str | None = None

def _listar_dispositivos_adb() -> list[dict]:
    import subprocess
    res = subprocess.run(["adb", "devices", "-l"], capture_output=True, text=True, timeout=10)
    dispositivos = []
    for line in (res.stdout or "").splitlines():
        line = line.strip()
        if not line or line.startswith("List of devices") or line.startswith("*"):
            continue
        parts = line.split()
        if len(parts) < 2:
            continue
        serial = parts[0]
        state = parts[1]
        meta = {}
        for token in parts[2:]:
            if ":" in token:
                k, v = token.split(":", 1)
                meta[k] = v
        dispositivos.append({
            "serial": serial,
            "status": state,
            "model": meta.get("model", ""),
            "device": meta.get("device", ""),
            "product": meta.get("product", ""),
        })
    return dispositivos

@app.get("/bot/adb/devices")
def api_bot_adb_devices():
    try:
        dispositivos = _listar_dispositivos_adb()
        return {"status": "success", "data": {"devices": dispositivos}}
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e) or repr(e))

@app.post("/bot/adb/pair")
def api_bot_adb_pair(req: AdbPairRequest):
    import subprocess
    ip = req.ip.strip()
    porta = req.porta.strip()
    codigo = req.codigo.strip()
    if not ip or not porta or not codigo:
        raise HTTPException(status_code=400, detail="Informe IP, porta de pareamento e código de 6 dígitos.")
    try:
        target = f"{ip}:{porta}"
        res = subprocess.run(["adb", "pair", target, codigo], capture_output=True, text=True, timeout=20)
        saida = ((res.stdout or "") + "\n" + (res.stderr or "")).strip()
        sucesso = res.returncode == 0 and ("successfully paired" in saida.lower() or "paired to" in saida.lower())
        return {
            "status": "success",
            "data": {
                "sucesso": sucesso,
                "saida": saida or "Sem saída do ADB.",
                "target": target,
            }
        }
    except subprocess.TimeoutExpired:
        raise HTTPException(status_code=504, detail="Tempo esgotado ao parear com o celular. Verifique se IP, porta e código estão corretos e na mesma rede Wi-Fi.")
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e) or repr(e))

@app.post("/bot/adb/connect")
def api_bot_adb_connect(req: AdbConnectRequest):
    import subprocess
    ip = req.ip.strip()
    porta = req.porta.strip()
    if not ip or not porta:
        raise HTTPException(status_code=400, detail="Informe IP e porta de conexão.")
    try:
        target = f"{ip}:{porta}"
        res = subprocess.run(["adb", "connect", target], capture_output=True, text=True, timeout=15)
        saida = ((res.stdout or "") + "\n" + (res.stderr or "")).strip()
        sucesso = res.returncode == 0 and ("connected to" in saida.lower() or "already connected" in saida.lower())
        return {
            "status": "success",
            "data": {
                "sucesso": sucesso,
                "saida": saida or "Sem saída do ADB.",
                "target": target,
                "devices": _listar_dispositivos_adb(),
            }
        }
    except subprocess.TimeoutExpired:
        raise HTTPException(status_code=504, detail="Tempo esgotado ao conectar no celular via ADB.")
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e) or repr(e))

@app.post("/bot/adb/disconnect")
def api_bot_adb_disconnect(req: AdbSerialRequest):
    import subprocess
    try:
        cmd = ["adb", "disconnect", req.serial.strip()] if (req.serial and req.serial.strip()) else ["adb", "disconnect"]
        res = subprocess.run(cmd, capture_output=True, text=True, timeout=10)
        saida = ((res.stdout or "") + "\n" + (res.stderr or "")).strip()
        return {
            "status": "success",
            "data": {
                "sucesso": res.returncode == 0,
                "saida": saida or "Desconectado.",
                "devices": _listar_dispositivos_adb(),
            }
        }
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e) or repr(e))

@app.post("/bot/adb/test")
def api_bot_adb_test(req: AdbSerialRequest):
    try:
        import uiautomator2 as u2
        dispositivos = _listar_dispositivos_adb()
        ativos = [d for d in dispositivos if d["status"] == "device"]
        serial = req.serial.strip() if (req.serial and req.serial.strip()) else (ativos[0]["serial"] if ativos else None)

        if not serial:
            return {
                "status": "success",
                "data": {
                    "sucesso": False,
                    "saida": "Nenhum dispositivo online encontrado via ADB.",
                    "devices": dispositivos,
                }
            }

        d = u2.connect(serial)
        info = d.info or {}
        return {
            "status": "success",
            "data": {
                "sucesso": True,
                "serial": serial,
                "model": info.get("productName") or info.get("model") or serial,
                "screen_on": bool(info.get("screenOn", True)),
                "width": info.get("displayWidth"),
                "height": info.get("displayHeight"),
                "current_package": info.get("currentPackageName"),
                "saida": f"Conectado com sucesso em {serial}!",
                "devices": dispositivos,
            }
        }
    except Exception as e:
        return {
            "status": "success",
            "data": {
                "sucesso": False,
                "saida": f"Falha ao comunicar com o aparelho via uiautomator2: {e}",
                "devices": _listar_dispositivos_adb(),
            }
        }

@app.post("/bot/ir-para-carrinho")
def api_bot_ir_para_carrinho(model_type: str = "lotofacil"):
    try:
        if model_type == "megasena":
            from megasena.bot_megasena import MegasenaBot
            bot = MegasenaBot()
        elif model_type == "quina":
            from quina.bot_quina import QuinaBot
            bot = QuinaBot(mapear_volante=False)
        else:
            from lotofacil.bot_lotofacil import LotofacilBot
            bot = LotofacilBot()
        sucesso = bot.ir_para_carrinho()
        return {"status": "success", "data": {"sucesso": sucesso}}
    except Exception as e:
        import traceback
        import logging
        logging.error(f"Erro em /bot/ir-para-carrinho: {traceback.format_exc()}")
        raise HTTPException(status_code=500, detail=str(e) or repr(e))

@app.post("/bot/ler-carrinho")
def api_bot_ler_carrinho(model_type: str = "lotofacil"):
    try:
        if model_type == "megasena":
            from megasena.bot_megasena import MegasenaBot
            bot = MegasenaBot()
        elif model_type == "quina":
            from quina.bot_quina import QuinaBot
            bot = QuinaBot(mapear_volante=False)
        else:
            from lotofacil.bot_lotofacil import LotofacilBot
            bot = LotofacilBot()
        jogos_lidos = bot.ler_jogos_do_carrinho()
        return {"status": "success", "data": {"jogos_lidos": jogos_lidos}}
    except Exception as e:
        import traceback
        import logging
        logging.error(f"Erro em /bot/ler-carrinho: {traceback.format_exc()}")
        raise HTTPException(status_code=500, detail=str(e) or repr(e))

@app.post("/bot/ir-e-ler-carrinho")
def api_bot_ir_e_ler_carrinho(model_type: str = "lotofacil"):
    try:
        import time

        if model_type == "megasena":
            from megasena.bot_megasena import MegasenaBot
            bot = MegasenaBot()
        elif model_type == "quina":
            from quina.bot_quina import QuinaBot
            bot = QuinaBot(mapear_volante=False)
        else:
            from lotofacil.bot_lotofacil import LotofacilBot
            bot = LotofacilBot()

        # Se ainda não estiver na tela do carrinho, navega até lá primeiro
        ja_no_carrinho = (
            bot.d(resourceId="br.gov.caixa.loterias.apostas:id/sv_carrinho").exists
            or bot.d(resourceId="br.gov.caixa.loterias.apostas:id/numerosText").exists
        )

        foi_carrinho = True
        if not ja_no_carrinho:
            foi_carrinho = bot.ir_para_carrinho()
            if foi_carrinho:
                time.sleep(1.0)

        if not foi_carrinho:
            return {
                "status": "success",
                "data": {
                    "foi_carrinho": False,
                    "jogos_lidos": [],
                    "motivo_falha": "Não foi possível navegar para o carrinho no app da Caixa."
                }
            }

        jogos_lidos = bot.ler_jogos_do_carrinho()
        return {
            "status": "success",
            "data": {
                "foi_carrinho": True,
                "jogos_lidos": jogos_lidos,
                "motivo_falha": getattr(bot, "ultimo_erro", None)
            }
        }
    except Exception as e:
        import traceback
        import logging
        logging.error(f"Erro em /bot/ir-e-ler-carrinho: {traceback.format_exc()}")
        raise HTTPException(status_code=500, detail=str(e) or repr(e))

@app.post("/bot/conciliar")
def api_bot_conciliar(req: BotConciliarRequest):
    try:
        from lotofacil.bot_lotofacil import LotofacilBot
        bot = LotofacilBot()
        resultado = bot.conciliar(req.jogos, req.lidos)
        return {"status": "success", "data": resultado}
    except Exception as e:
        import traceback
        import logging
        logging.error(f"Erro em /bot/conciliar: {traceback.format_exc()}")
        raise HTTPException(status_code=500, detail=str(e) or repr(e))

@app.post("/bot/lancar-jogos")
def api_bot_lancar_jogos(req: BotLancarRequest):
    try:
        from sqlalchemy import text
        import time
        from datetime import datetime
        import logging

        if req.model_type == "megasena":
            from megasena.bot_megasena import MegasenaBot, logger as mega_logger
            bot = MegasenaBot()
            table_name = "megasena_fechamento_jogos"
            app_logger = mega_logger
        elif req.model_type == "quina":
            from quina.bot_quina import QuinaBot, logger as quina_logger
            bot = QuinaBot()
            table_name = "quina_fechamento_jogos"
            app_logger = quina_logger
        elif req.model_type == "estrategia":
            from lotofacil.bot_lotofacil import LotofacilBot
            bot = LotofacilBot()
            table_name = "estrategia_fechamento_jogos"
            app_logger = logging.getLogger()
        else:
            from lotofacil.bot_lotofacil import LotofacilBot
            bot = LotofacilBot()
            table_name = "lotofacil_fechamento_jogos"
            app_logger = logging.getLogger()

        def log_info(msg):
            app_logger.info(msg)
            if app_logger != logging.getLogger():
                logging.info(msg)

        hora_inicio = datetime.now(RECIFE_TZ)
        inicio_fase1 = time.time()
        ids_lancados = []

        def on_jogo_adicionado(index):
            if req.ids and index < len(req.ids):
                jogo_id = req.ids[index]
                ids_lancados.append(jogo_id)
                try:
                    with engine_app.begin() as conn:
                        conn.execute(
                            text(f"UPDATE {table_name} SET status = '3' WHERE id = :id"),
                            {"id": jogo_id}
                        )
                except Exception as ex:
                    app_logger.warning(f"Erro ao atualizar status do jogo {jogo_id} para 3 no Python: {ex}")
                    logging.warning(f"Erro ao atualizar status do jogo {jogo_id} para 3: {ex}")

        sucesso = bot.lancar_jogos(req.jogos, on_jogo_adicionado=on_jogo_adicionado)
        duracao_fase1 = time.time() - inicio_fase1
        hora_fim = datetime.now(RECIFE_TZ)

        def format_time(seconds):
            mins, secs = divmod(int(seconds), 60)
            hrs, mins = divmod(mins, 60)
            return f"{hrs:02d}:{mins:02d}:{secs:02d}"

        log_info("")
        log_info("======================================================")
        log_info("        RESUMO DE TEMPO DO LANÇAMENTO (ETAPA 1)       ")
        log_info("======================================================")
        log_info(f"Horário de Início : {hora_inicio.strftime('%d/%m/%Y %H:%M:%S')}")
        log_info(f"Horário de Término: {hora_fim.strftime('%d/%m/%Y %H:%M:%S')}")
        log_info(f"Tempo de Lançamento: {format_time(duracao_fase1)} ({duracao_fase1:.2f}s)")
        log_info("======================================================")
        log_info("")

        return {
            "status": "success",
            "data": {
                "sucesso": sucesso,
                "ids_lancados": ids_lancados,
                "motivo_falha": getattr(bot, "ultimo_erro", None)
            }
        }
    except Exception as e:
        import traceback
        import logging
        logging.error(f"Erro em /bot/lancar-jogos: {traceback.format_exc()}")
        raise HTTPException(status_code=500, detail=str(e) or repr(e))

@app.post("/bot/lancar-e-conciliar")
def api_bot_lancar_e_conciliar(req: BotLancarRequest):
    try:
        from sqlalchemy import text
        import time
        from datetime import datetime, timedelta
        import logging

        if req.model_type == "megasena":
            from megasena.bot_megasena import MegasenaBot, logger as mega_logger
            bot = MegasenaBot()
            table_name = "megasena_fechamento_jogos"
            app_logger = mega_logger
        elif req.model_type == "quina":
            from quina.bot_quina import QuinaBot, logger as quina_logger
            bot = QuinaBot()
            table_name = "quina_fechamento_jogos"
            app_logger = quina_logger
        elif req.model_type == "estrategia":
            from lotofacil.bot_lotofacil import LotofacilBot
            bot = LotofacilBot()
            table_name = "estrategia_fechamento_jogos"
            app_logger = logging.getLogger()
        else:
            from lotofacil.bot_lotofacil import LotofacilBot
            bot = LotofacilBot()
            table_name = "lotofacil_fechamento_jogos"
            app_logger = logging.getLogger()

        def log_info(msg):
            app_logger.info(msg)
            if app_logger != logging.getLogger():
                logging.info(msg)

        hora_inicio = datetime.now(RECIFE_TZ)
        inicio_fase1 = time.time()

        def on_jogo_adicionado(index):
            if req.ids and index < len(req.ids):
                try:
                    with engine_app.begin() as conn:
                        conn.execute(
                            text(f"UPDATE {table_name} SET status = '3' WHERE id = :id"),
                            {"id": req.ids[index]}
                        )
                except Exception as ex:
                    logging.warning(f"Erro ao atualizar status do jogo {req.ids[index]} para 3: {ex}")

        sucesso_lancamento = bot.lancar_jogos(req.jogos, on_jogo_adicionado=on_jogo_adicionado)
        fim_fase1 = time.time()
        duracao_fase1 = fim_fase1 - inicio_fase1

        duracao_fase2 = 0.0
        conciliacao = None
        foi_carrinho = False

        if sucesso_lancamento:
            log_info("--- INICIANDO FASE 2: CONCILIAÇÃO NO CARRINHO ---")
            inicio_fase2 = time.time()
            time.sleep(1)
            foi_carrinho = bot.ir_para_carrinho()
            if foi_carrinho:
                if req.model_type == "quina":
                    jogos_lidos = bot.ler_jogos_do_carrinho(total_esperado=len(req.jogos) + len(req.jogos_esperados_carrinho))
                else:
                    jogos_lidos = bot.ler_jogos_do_carrinho()
                conciliacao = bot.conciliar(req.jogos, jogos_lidos, req.jogos_esperados_carrinho)
            fim_fase2 = time.time()
            duracao_fase2 = fim_fase2 - inicio_fase2

        hora_fim = datetime.now(RECIFE_TZ)
        duracao_total = (hora_fim - hora_inicio).total_seconds()

        def format_time(seconds):
            mins, secs = divmod(int(seconds), 60)
            hrs, mins = divmod(mins, 60)
            return f"{hrs:02d}:{mins:02d}:{secs:02d}"

        log_info("")
        log_info("======================================================")
        log_info("        RESUMO DE TEMPO DA EXECUÇÃO DO ROBÔ           ")
        log_info("======================================================")
        log_info(f"Horário de Início : {hora_inicio.strftime('%d/%m/%Y %H:%M:%S')}")
        log_info(f"Horário de Término: {hora_fim.strftime('%d/%m/%Y %H:%M:%S')}")
        log_info(f"Fase 1 (Lançamento):  {format_time(duracao_fase1)} ({duracao_fase1:.2f}s)")
        if sucesso_lancamento:
            log_info(f"Fase 2 (Conciliação): {format_time(duracao_fase2)} ({duracao_fase2:.2f}s)")
        log_info(f"Tempo Total do Robô : {format_time(duracao_total)} ({duracao_total:.2f}s)")
        log_info("======================================================")
        log_info("")

        return {
            "status": "success",
            "data": {
                "sucesso_lancamento": sucesso_lancamento,
                "foi_carrinho": foi_carrinho,
                "conciliacao": conciliacao,
                "motivo_falha": getattr(bot, "ultimo_erro", None)
            }
        }
    except Exception as e:
        import traceback
        import logging
        logging.error(f"Erro em /bot/lancar-e-conciliar: {traceback.format_exc()}")
        raise HTTPException(status_code=500, detail=str(e) or repr(e))

if __name__ == "__main__":
    import uvicorn
    uvicorn.run("lotofacil.main:app", host="127.0.0.1", port=5000, reload=True)
