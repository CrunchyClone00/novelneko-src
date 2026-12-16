const novelsJSONUrl = "lightnovel.json"; 

const novelGrid = document.querySelector(".novel-grid");

function createNovelCard(novel) {
    const a = document.createElement("a");
    a.href = novel.link || "#";
    a.className = "novel-card";

    const img = document.createElement("img");
    img.src = novel.image;
    img.alt = novel.title;

    const info = document.createElement("div");
    info.className = "novel-info";

    const h3 = document.createElement("h3");
    h3.textContent = novel.title;

    const span = document.createElement("span");
    span.textContent = novel.subtitle || "";

    info.appendChild(h3);
    info.appendChild(span);

    a.appendChild(img);
    a.appendChild(info);

    return a;
}

async function loadNovels() {
    try {
        const response = await fetch(novelsJSONUrl + '?v=' + Date.now(), { cache: 'no-store' });
        if (!response.ok) throw new Error("Impossible de charger le fichier JSON.");
        const novels = await response.json();

        novels.forEach(novel => {
            const card = createNovelCard(novel);
            novelGrid.appendChild(card);
        });
    } catch (error) {
        console.error("Erreur:", error);
        novelGrid.innerHTML = "<p style='color:red;'>Impossible de charger les novels.</p>";
    }
}

loadNovels();
