# NEMAR Hosting Data Sync

A PHP script that syncs dataset metadata to the NEMAR database. It reads dataset metadata from local JSON files, collects file/channel/HED information from git repositories, and pushes everything to the NEMAR API.

## Requirements

- PHP with `curl` and `json` extensions
- `git`

## Setup

Create a `nemar-credentials.json` file in the same directory as the script with your NEMAR API credentials:

```json
[
  {
    "type": "production",
    "api_url": "https://nemar.org/api/dataexplorer/datapipeline",
    "username": "<your-username>",
    "password": "<your-password>"
  }
]
```

Multiple entries can be added to the array to sync to multiple API endpoints (e.g., production and staging).

## Usage

```bash
php data_sync_process_devel.php \
  --data_storage=<path> \
  --metadata_dir=<path> \
  --datasets <ids>
```

### Options

| Option | Description |
|---|---|
| `--data_storage=<path>` | Path to the dataset git repositories (e.g., `/expanse/projects/nemar/openneuro`) |
| `--metadata_dir=<path>` | Path to the directory containing dataset JSON metadata files (can be relative) |
| `--datasets <ids>` | Comma-separated dataset IDs to process (e.g., `nm000107` or `nm000107,nm000108`) |

### Example

```bash
cd /expanse/projects/nemar/data_processing/hosting_data

php data_sync_process_devel.php \
  --data_storage=/expanse/projects/nemar/openneuro \
  --metadata_dir=metadata \
  --datasets nm000107
```

## What it does

For each dataset ID provided, the script performs these steps in order:

1. **Read metadata JSON** - Reads `<metadata_dir>/<dataset_id>.json` and extracts dataset fields (name, authors, license, modalities, etc.)
2. **Save CSV files** - Writes `insert_openneuro_data.csv` and `insert_openneuro_supplementary_dataset.csv` to the output directory
3. **Collect file metadata** - From the dataset's git repository at `<data_storage>/<dataset_id>`, gathers:
   - HED version and annotation status
   - Git local and remote tags
   - File formats, run count, event count
   - Channel counts (from JSON or TSV channel files)
   - Actual disk size and zip file size
4. **Generate access token** - Authenticates with the NEMAR API using `nemar-credentials.json`
5. **Delete existing records** - Removes old entries for the dataset from these API tables:
   - `dataexplorer_dataset`
   - `dataexplorer_extra_dataset`
   - `dataexplorer_dataset_channel_count`
   - `dataexplorer_supplementary_dataset`
6. **Insert new records** - Uploads the collected metadata to the NEMAR API

## Output

The script creates a timestamped directory in the current working directory:

```
update_log_YYYYMMDDHHMMSS/
  insert_openneuro_data.csv
  insert_openneuro_supplementary_dataset.csv
  file_metadata.csv
  channel_count.csv
  hed_version.csv
```

## Configuration files

| File | Description |
|---|---|
| `nemar-credentials.json` | API credentials (username, password, api_url) for token generation |
| `nemar-tokens.json` | Generated automatically; stores access tokens for API calls |
