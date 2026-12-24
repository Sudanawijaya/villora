"""Run in the launcher process using only the project's Windows environment."""
import sys
from pathlib import Path

root = Path(__file__).resolve().parent
sys.path.extend([str(root), str(root / ".venv" / "Lib" / "site-packages")])

if __name__ == "__main__":
    import uvicorn

    uvicorn.run("main:app", host="127.0.0.1", port=8015, access_log=False)
