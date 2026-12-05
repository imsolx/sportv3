const { execFileSync } = require("node:child_process");
const path = require("node:path");

const repo = path.resolve(__dirname, "..");
const branch = "refs/heads/main";

function git(...args) {
    return execFileSync("git", args, {
        cwd: repo,
        encoding: "utf8",
        stdio: ["ignore", "pipe", "inherit"],
    }).trim();
}

function publish() {
    const next = git("rev-parse", "--verify", branch);
    git("fetch", "--no-tags", "origin", branch);
    const previous = git("rev-parse", "--verify", "FETCH_HEAD");

    if (previous === next) {
        console.log("GitHub main is already up to date.");
        return;
    }

    try {
        git("merge-base", "--is-ancestor", previous, next);
    } catch {
        throw new Error("Local main must include the current GitHub main before publishing.");
    }

    const backup = `backup/main-${previous.slice(0, 12)}`;
    const backupRef = `refs/tags/${backup}`;
    // Require main to still be the same commit we are backing up.
    git(
        "push",
        "--atomic",
        `--force-with-lease=${branch}:${previous}`,
        "origin",
        `${previous}:${backupRef}`,
        `${next}:${branch}`,
    );

    const refs = new Map(
        git("ls-remote", "origin", branch, backupRef)
            .split("\n")
            .map((line) => {
                const [commit, ref] = line.split(/\s+/);
                return [ref, commit];
            }),
    );
    if (refs.get(branch) !== next || refs.get(backupRef) !== previous) {
        throw new Error("GitHub refs changed or could not be verified after publishing.");
    }

    console.log(`Published main at ${next.slice(0, 12)} and backed up its previous version as ${backup}.`);
}

try {
    publish();
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
