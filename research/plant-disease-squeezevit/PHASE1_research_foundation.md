# Phase 1 — Research Foundation
**Working title:** Lesion-Grounded SqueezeViT: An Explainable, Lightweight Hybrid CNN–Transformer for Plant Leaf Disease Recognition that Generalises from Laboratory to Field Images

Status: Phase 1 draft (literature positioning, gap, novelty, methodology).
No experiments have been run yet, so this document contains **no results**. Every number below is either taken from a cited source or labelled as a *target/hypothesis*.

---

## 1. Honest novelty assessment of the original idea

**The original proposal:** CNN + SqueezeNet + ViT + attention + Grad-CAM, evaluated on PlantVillage/PlantDoc.

**Verdict:** As stated, this proposal is **not novel enough for a good SCIE journal**. Reviewers in *Computers and Electronics in Agriculture*, *Ecological Informatics*, *Plant Methods* and similar journals now routinely reject "architecture X + architecture Y + Grad-CAM, 99% on PlantVillage" papers. The reasons:

| Claimed element | Already done by (examples) | Consequence |
|---|---|---|
| Hybrid CNN + ViT for leaf disease | PlantXViT (VGG16 blocks + Inception + ViT, 0.8 M params) [8]; MobileH-Transformer [5]; CNN–Transformer for tomato [6]; ViT-meets-CNN study [7]; MobilePlantViT [9]; Multi-kernel Inception ViT [10]; systematic review of CNN–ViT integration [11] | "Hybrid" alone is no longer a contribution |
| Lightweight backbone | SqueezeNet on tomato leaves [12]; TinyCNN, 193 K params [17]; lightweight ViTs [13, 14] | Being lightweight is a requirement, not a contribution |
| Grad-CAM explanations | Nearly every recent paper, e.g. [8, 15, 16] | Qualitative heat-maps are not a contribution |
| ~99% accuracy on PlantVillage | Saturated since Mohanty et al. 2016 [2] | Reviewers know PlantVillage is biased [4] |

**What *does* seem to be open** (my searches found no SqueezeNet-Fire + ViT hybrid, and the gaps below are flagged in recent literature):

1. **The lab-to-field generalisation collapse.** Models trained on PlantVillage reach about 99% in-distribution but fall sharply on field images. Mohanty et al. reported a drop from 99% to 31% [2]. Recent preprints report 99.8% → 28.6% (MobileNetV2) and 98.9% → 11.5% disease-F1 [17, 18]. Noyan showed that a model trained on **only 8 background pixels** reaches 49% accuracy on PlantVillage, against 2.6% for chance, which demonstrates capture/background bias [4].
2. **Explanations are judged by eye, not measured.** Recent papers say outright that a proper XAI evaluation needs lesion masks plus the pointing game or deletion/insertion metrics, and that their own evaluation was qualitative [15]. Only a few studies report such metrics [16].
3. **Explanations are not used during training.** "Right for the right reasons" training [22, 23] has been applied to plant phenotyping data [23], but rarely to lightweight leaf-disease classifiers. To my knowledge (to be confirmed by a systematic Scopus search), it has not been used to fight PlantVillage shortcut learning.
4. **Pixel-level in-the-wild lesion masks are now available.** PlantSeg (2024) has about 11.4 K in-the-wild images with expert-checked lesion masks across 115 disease categories [19]. This makes *quantitative* XAI evaluation and mask-supervised training feasible for the first time at scale.

**Conclusion:** the paper should be repositioned. SqueezeViT is the *vehicle*. The *scientific contribution* is **lesion-grounded training plus a quantitative protocol for shortcut and explanation evaluation, which together improve lab-to-field generalisation at a low compute budget.** That framing is defensible because it makes a falsifiable claim: grounding reduces background reliance *and* improves the cross-dataset score, measured with statistics.

---

## 2. Research gap statement (for the manuscript)

> Existing lightweight CNN–Transformer hybrids for plant disease recognition report near-saturated accuracy on laboratory datasets but (i) are rarely tested on independent field images, where accuracy is known to collapse; (ii) justify their explanations through qualitative heat-maps, without measuring whether the model looks at the lesion or at acquisition artefacts; and (iii) do not use explanation signals during training to suppress shortcut features. There is therefore no lightweight (< 5 M parameters), edge-deployable model whose *reliance on lesion evidence* is both enforced during training and quantitatively verified, and whose benefit is shown across laboratory-to-field domain shifts.

## 3. Research questions and hypotheses

- **RQ1.** Does a SqueezeNet-Fire local stem with a compact Transformer encoder match or beat equally sized CNN-only and ViT-only baselines, both in-distribution and cross-dataset?
- **RQ2.** Does lesion-grounded training (mask-alignment loss plus background-counterfactual augmentation) reduce shortcut reliance, as measured by the background-probe accuracy and the explanation metrics?
- **RQ3.** Does the reduced shortcut reliance translate into better lab→field and field→field generalisation?
- **RQ4.** What is the accuracy–efficiency trade-off (parameters, FLOPs, CPU/edge latency)?

**H1:** Grounding significantly increases cross-dataset macro-F1 (paired test across 5 seeds; α = 0.05), with ≤ 1 percentage point loss in-distribution.
**H2:** Grounding significantly increases the energy-in-lesion ratio and the pointing-game score, and decreases background-probe accuracy.
(These are hypotheses. If they fail, a well-documented negative result on H1 with confirmed H2 is still publishable.)

## 4. Contributions (draft, to be confirmed only after experiments)

1. **LG-SqueezeViT**, a lightweight hybrid with three parts: a SqueezeNet Fire-module stem for local texture, a **Lesion-Gated Token Attention (LGTA)** module that predicts a spatial lesion-saliency gate and uses it to re-weight tokens before global self-attention, and a compact Transformer encoder for global context. (Target: < 3 M parameters, < 1 GFLOP at 224².)
2. **Lesion-grounded training objective**: classification loss + an explanation-alignment loss that penalises gradient-attribution and gate mass outside leaf/lesion masks (an RRR-style loss [22]) + **background-counterfactual augmentation** (the segmented leaf is pasted on field backgrounds).
3. **Shortcut and explanation evaluation protocol**: (a) a background-probe test following Noyan [4]; (b) pointing game, energy-in-lesion ratio and IoU against PlantSeg masks; (c) deletion/insertion AUC with a random-map control.
4. **A cross-domain benchmark** with matched classes: PlantVillage → PlantDoc, PlantVillage → PlantSeg-classification subset, and an **independent in-house field test set** (see §8). Statistical testing covers 5 seeds.
5. Open code, trained weights and split files for reproducibility.

Point 1 alone would be incremental. Points 2–4 carry the novelty. The manuscript must say this explicitly, which reviewers appreciate.

---

## 5. Datasets

| Dataset | Content | Licence (verify before use) | Role |
|---|---|---|---|
| PlantVillage [1] | ~54 K lab images, 38 classes, 14 crops, uniform background | Commonly redistributed under CC BY-SA / CC0 mirrors. **Check the specific mirror you download.** | Source domain (training) |
| PlantDoc [3] | 2,598 field images, 13 species, 27 classes (paper count; mirrors differ) | CC BY 4.0 (GitHub repo) | Target domain (cross-dataset test), field-to-field training |
| PlantSeg [19] | ~11.4 K in-the-wild disease images with pixel masks plus ~8 K healthy images, 115 disease categories | Check Zenodo record licence | Lesion masks for grounding loss and XAI metrics; second target domain |
| In-house field set (§8) | Smartphone images of locally grown crops, labels confirmed by a pathologist | Your institution: ethics/consent not needed for plants, but document provenance | Truly independent test set |

**Class matching:** only the PlantVillage∩PlantDoc and PlantVillage∩PlantSeg intersecting classes (same crop and disease) are used for cross-dataset tests. The mapping table will be published.

**Splitting and leakage prevention:**
- PlantVillage contains several photographs of the *same leaf*. Images are grouped by leaf ID where the filenames allow it. Otherwise, groups are formed with perceptual-hash (pHash, Hamming ≤ 6) clustering, and splitting is done **by group** (70/15/15, stratified, fixed seed). All augmented copies of an image stay in its split.
- Near-duplicate checks are also run *across* datasets (pHash) before cross-dataset testing.
- Hyper-parameters are tuned **only** on the source validation split. The target domains are never used for tuning or early stopping.
- Split CSVs are released.

**Leaf masks for PlantVillage:** these are generated with a classical pipeline (HSV/ExG thresholding + GrabCut in OpenCV) and spot-checked on 200 images. PlantSeg provides lesion masks directly.

---

## 6. Proposed methodology

### 6.1 Architecture (LG-SqueezeViT)

```
Input 224×224×3
 └─ Stem: conv3×3/2 (64) → maxpool → Fire(16,64,64) ×2 → maxpool → Fire(32,128,128) ×2   [SqueezeNet 1.1 Fire modules, ImageNet-pretrained]
      → feature map F ∈ R^{256×28×28}
 └─ Downsample conv/2 → F' ∈ R^{256×14×14} → 1×1 proj to d=192 → tokens X ∈ R^{196×192} (+ learnable pos-emb, + [CLS])
 └─ LGTA: gate g = σ(Conv1×1(DWConv3×3(F')))  ∈ [0,1]^{14×14}
          X̃_i = X_i · (1 + α g_i)          (residual gating, α learnable, init 0.5)
 └─ Transformer encoder: L=6 blocks, h=3 heads, MLP ratio 2, DropPath 0.1
 └─ Head: LayerNorm([CLS] ⊕ GAP(tokens weighted by g)) → Linear(C)
```

### 6.2 Mathematical formulation

Fire module: $\mathrm{Fire}(x)=\big[\,\mathrm{ReLU}(W_{1\times1}^{e} * s)\;\|\;\mathrm{ReLU}(W_{3\times3}^{e} * s)\,\big],\; s=\mathrm{ReLU}(W^{s}_{1\times1} * x)$

Self-attention with gated tokens: $\mathrm{Attn}(\tilde X)=\mathrm{softmax}\!\big(\tfrac{(\tilde XW_Q)(\tilde XW_K)^\top}{\sqrt{d_h}}\big)\tilde XW_V$

Training objective, for an image $x$, label $y$, and leaf/lesion mask $M$ (downsampled to 14×14; $\bar M = 1-M$):

$$\mathcal{L} = \underbrace{\mathcal{L}_{CE}^{\text{LS}}(f(x),y)}_{\text{label-smoothed CE}} + \lambda_1 \underbrace{\big\|\bar M \odot \nabla_x \log p_y(x)\big\|_2^2}_{\text{RRR input-gradient penalty}} + \lambda_2 \underbrace{\frac{\sum \bar M\odot g}{\sum g+\epsilon}}_{\text{gate-outside-mask}} + \lambda_3\, \mathcal{L}_{CE}\big(f(\tilde x_{bg}),y\big)$$

where $\tilde x_{bg} = M_{\text{leaf}}\odot x + (1-M_{\text{leaf}})\odot b$, with $b$ a random field background (counterfactual augmentation). When only leaf masks exist (PlantVillage), $M=M_{\text{leaf}}$. When lesion masks exist (PlantSeg), $M=M_{\text{lesion}}$ dilated by 2 tokens.

### 6.3 Evaluation metrics

- **Classification:** accuracy, macro-precision, macro-recall, macro-F1 (primary metric, given class imbalance), per-class confusion matrix, one-vs-rest macro ROC-AUC.
- **Efficiency:** parameters, FLOPs (fvcore/thop), latency (batch 1, CPU and Raspberry Pi 4 or an Android phone via ONNX/TFLite), peak memory, model size after INT8 quantisation.
- **Shortcut probe:** retrain the linear head on features of *background-only* images (leaf masked out). Lower accuracy means less background information in the features (adapted from [4]).
- **XAI** (Grad-CAM [20], Grad-CAM++, attention rollout, and the LGTA gate itself): pointing-game hit rate, energy-in-lesion ratio $\sum (M\odot S)/\sum S$, IoU at the top 15% of saliency, and deletion/insertion AUC with a random-saliency control.
- **Statistics:** 5 seeds per configuration. Report mean ± SD and 95% bootstrap CIs. Compare against the strongest baseline with McNemar's test (per-image, fixed seed) and a paired Wilcoxon/t-test across seeds, applying Holm correction for multiple comparisons.

### 6.4 Baselines (same training recipe and input size)

CNN: a custom 4-block CNN, SqueezeNet 1.1, MobileNetV3-S, EfficientNet-B0, ResNet-18.
ViT/hybrid: ViT-Tiny, DeiT-Tiny, MobileViT-XS, EfficientFormer-L1 (via `timm`), plus a re-implementation of PlantXViT [8] if feasible.

### 6.5 Ablation plan

| ID | Stem | LGTA | λ1 RRR | λ2 gate | λ3 BG-swap | Purpose |
|---|---|---|---|---|---|---|
| A0 | Fire | – | – | – | – | plain SqueezeViT |
| A1 | Fire | ✓ | – | – | – | effect of gate alone |
| A2 | Fire | ✓ | ✓ | – | – | + gradient grounding |
| A3 | Fire | ✓ | ✓ | ✓ | – | + gate grounding |
| A4 | Fire | ✓ | ✓ | ✓ | ✓ | full model |
| A5 | Fire | – | – | – | ✓ | augmentation-only control (important!) |
| A6 | MobileNet stem | ✓ | ✓ | ✓ | ✓ | is the Fire stem necessary? |
| A7 | Fire | ✓ | ✓ | ✓ | ✓, L∈{2,4,6,8} | depth sensitivity |

A5 is the key control. If background swapping alone explains all of the gain, the paper has to say so.

### 6.6 Experimental protocols

- **P1, in-distribution:** PlantVillage → PlantVillage test (sanity check only; expected to saturate).
- **P2, lab→field:** PlantVillage → PlantDoc and PlantSeg (matched classes). **This is the headline result.**
- **P3, field→field:** PlantSeg-cls → PlantDoc, and the reverse.
- **P4, independent:** best models from P2/P3 → in-house field set, with no fine-tuning.
- **P5, few-shot adaptation (optional):** 5/10/20 labelled target images per class.

Training: AdamW, lr 5e-4 (head) / 1e-4 (stem), cosine schedule, 100 epochs, batch 64, 224², label smoothing 0.1, RandAugment + RandomResizedCrop + ColorJitter, AMP. Hyper-parameter search with Optuna (30 trials, source validation macro-F1) over λ1–λ3, lr, depth, and DropPath. Hardware: one GPU with 12–24 GB is sufficient; the full study needs about 150–250 GPU-hours (an estimate).

---

## 7. Threats to validity (to put in the Limitations section)

- Automatically generated PlantVillage leaf masks are imperfect, and the grounding may inherit their errors.
- Class intersection across datasets is small, so cross-dataset tests cover a subset of diseases.
- Grad-CAM metrics depend on the target layer chosen; this will be fixed *a priori* and reported.
- Lesion masks reward "lesion-looking" pixels, but some diseases (e.g., viral mosaic) are diffuse. The evaluation will be stratified by disease type.
- The in-house set will be small and from one geography.

---

## 8. How your lab can genuinely strengthen the paper

**Field images (high value).** An independent, well-labelled field test set is the single strongest addition, because most competing papers lack one.
- Target: ≥ 30–50 images per class for 6–10 classes that overlap with PlantVillage (tomato, potato, pepper, grape and apple are the easiest). Capture with 2–3 different smartphones, at different times of day, with natural backgrounds.
- **Labels must be confirmed by a qualified plant pathologist or agronomist.** That person should be a genuine collaborator or co-author, credited for their real contribution (CRediT taxonomy).
- Record EXIF metadata, location, date and device, and release the images under CC BY 4.0 if your institution allows.

**Microscope (moderate value, used correctly).** The classifier works on macroscopic leaf images, so microscopy is **not** model input. It can **verify the ground truth**: for a subset of fungal or oomycete samples (e.g., early blight *Alternaria*, late blight *Phytophthora*), spore/mycelium microscopy confirms the pathogen. You can then report "x% of field labels were microscopically confirmed", which is a strong label-quality statement. Bacterial and viral diseases need other confirmation methods (e.g., PCR/ELISA), which is likely outside a pharma lab's scope, so state that as a limitation.

**Things to avoid:** your SSD, CADD, API and MedChem departments are not relevant to this study. Do not add them for breadth, because reviewers penalise scope creep. A separate, later paper (e.g., microscopy image analysis in pharmaceutical QC) could use those resources properly.

---

## 9. Title options (to finalise after results)

1. *Lesion-Grounded SqueezeViT: Explainable Lightweight Hybrid Learning for Laboratory-to-Field Plant Disease Recognition* (recommended)
2. *Beyond PlantVillage Accuracy: Explanation-Guided Lightweight CNN–Transformer Training for Generalisable Plant Leaf Disease Classification*
3. *An Explainable and Lightweight Hybrid CNN–SqueezeNet–Vision Transformer with Lesion-Gated Attention for Cross-Dataset Plant Disease Detection* (closest to your original)

---

## 10. Seed reference list (verification status shown)

✔ = DOI/identifier confirmed in my searches or a long-established reference; ◐ = seen only in secondary listings or as a preprint, so **verify before citing**.
This list has 23 entries, below your target of 25–40, and I have not added any I could not trace. Use the Scopus/WoS search strings in §11 to complete it.

**Datasets and bias**
1. ✔ Hughes, D.P., Salathé, M. (2015). An open access repository of images on plant health… arXiv:1511.08060. https://doi.org/10.48550/arXiv.1511.08060
2. ✔ Mohanty, S.P., Hughes, D.P., Salathé, M. (2016). Using deep learning for image-based plant disease detection. *Frontiers in Plant Science* 7:1419. https://doi.org/10.3389/fpls.2016.01419 (pre-2021; foundational)
3. ✔ Singh, D. et al. (2020). PlantDoc: A dataset for visual plant disease detection. *CoDS-COMAD 2020*, ACM, 249–253. https://doi.org/10.1145/3371158.3371196
4. ✔ Noyan, M.A. (2022). Uncovering bias in the PlantVillage dataset. arXiv:2206.04374. https://arxiv.org/abs/2206.04374
19. ✔ Wei, T. et al. (2024). PlantSeg: A large-scale in-the-wild dataset for plant disease segmentation. arXiv:2409.04038. https://arxiv.org/abs/2409.04038 (check for a later journal version)

**Hybrid / lightweight models (2021–2026)**
5. ✔ MobileH-Transformer: real-time leaf disease detection using a hybrid deep learning approach. *Crop Protection* 189 (2025). https://doi.org/10.1016/j.cropro.2024.107002
6. ✔ Using a hybrid CNN with a Transformer model for tomato leaf disease detection. *Agronomy* 14(4):673 (2024). https://doi.org/10.3390/agronomy14040673
7. ✔ Vision transformer meets convolutional neural network for plant disease classification. *Ecological Informatics* (2023). https://doi.org/10.1016/j.ecoinf.2023.102245
8. ✔ Thakur, P.S., Khanna, P., Sheorey, T., Ojha, A. (2022). Explainable vision transformer enabled CNN for plant disease identification: PlantXViT. arXiv:2207.07919. https://doi.org/10.48550/arXiv.2207.07919 (◐ journal version not confirmed)
9. ◐ MobilePlantViT: A mobile-friendly hybrid ViT for generalized plant disease image classification (2025). arXiv:2503.16628. https://arxiv.org/abs/2503.16628
10. ✔ Multi-kernel inception-enhanced vision transformer for plant leaf disease recognition. *Scientific Reports* (2025). https://www.nature.com/articles/s41598-025-16142-x
11. ✔ Integrating CNNs and Vision Transformers for plant disease detection: a systematic review. *Gesunde Pflanzen* (Springer, 2026). https://doi.org/10.1007/s10343-026-01480-1
12. ◐ SqueezeNet-based tomato leaf disease classification. *Int. J. Computational Intelligence Systems* (2025). https://doi.org/10.1007/s44196-025-00978-2 (confirm the exact title)
13. ✔ A deep learning based approach for automated plant disease classification using vision transformer. *Scientific Reports* (2022). https://pmc.ncbi.nlm.nih.gov/articles/PMC9262884/
14. ✔ A multitask learning-based vision transformer for plant disease localization and classification. *IJCIS* (2024). https://doi.org/10.1007/s44196-024-00597-3
— ◐ TrIncNet, *Front. Plant Sci.* (2023). https://doi.org/10.3389/fpls.2023.1221557 ; ◐ PMVT, *Front. Plant Sci.* (2023). https://doi.org/10.3389/fpls.2023.1256773 (seen only in reference lists)

**Explainability evaluation in plant disease**
15. ✔ TomaNet-6H: transparent tomato disease detection using a modified CNN with Grad-CAM. PMC13739522. https://pmc.ncbi.nlm.nih.gov/articles/PMC13739522
16. ✔ Lightweight ViT and ResNet-9 for real-time plant disease/pest classification with SHAP explainability. PMC13169759. https://pmc.ncbi.nlm.nih.gov/articles/PMC13169759/

**Cross-dataset evidence (preprints, so cite carefully)**
17. ◐ TinyCNN: A 193K-parameter network for on-device plant disease detection, with a cross-dataset robustness diagnosis. arXiv:2609.20290.
18. ◐ Multi-crop leaf disease recognition: a unified benchmark and cross-region study. arXiv:2610.04456.

**Core methods**
20. ✔ Selvaraju, R.R. et al. (2020). Grad-CAM: Visual explanations from deep networks via gradient-based localization. *IJCV* 128:336–359. https://doi.org/10.1007/s11263-019-01228-7
21. ✔ Iandola, F.N. et al. (2016). SqueezeNet. arXiv:1602.07360; Dosovitskiy, A. et al. (2021). An image is worth 16×16 words. *ICLR 2021*, arXiv:2010.11929; Mehta & Rastegari (2022). MobileViT. *ICLR 2022*, arXiv:2110.02178.
22. ✔ Ross, A.S., Hughes, M.C., Doshi-Velez, F. (2017). Right for the right reasons: training differentiable models by constraining their explanations. *IJCAI 2017*. https://doi.org/10.24963/ijcai.2017/371
23. ✔ Schramowski, P. et al. (2020). Making deep neural networks right for the right scientific reasons by interacting with their explanations. *Nature Machine Intelligence* 2:476–486. https://doi.org/10.1038/s42256-020-0212-3

## 11. Search strings to complete the 25–40 paper review

Scopus (`TITLE-ABS-KEY`, 2021–2026, articles in journals):
- `("plant disease" OR "leaf disease") AND ("vision transformer" OR "transformer") AND (hybrid OR CNN) AND (lightweight OR mobile OR efficient)`
- `("plant disease" OR "leaf disease") AND ("domain shift" OR "cross-dataset" OR "domain generalization" OR "field images") AND (PlantVillage OR PlantDoc)`
- `("plant disease") AND ("explainab*" OR "Grad-CAM" OR "interpretab*") AND ("pointing game" OR "deletion" OR "faithfulness" OR "localization")`
- `("shortcut learning" OR "dataset bias" OR "spurious correlation") AND (plant OR agricultur*)`

Screening: PRISMA-style flow (identified → screened → eligible → included), with a table of dataset, model, parameters, in-distribution and cross-dataset accuracy, and XAI type (qualitative/quantitative). That table becomes Table 1 of the paper and makes the gap visible.

---

## 12. Next steps (Phase 2)

1. You confirm the repositioned framing (§1, §4) and choose a title direction (§9).
2. I write the reproducible PyTorch code base: data download/splitting with group-aware pHash, leaf-mask generation, baselines via `timm`, LG-SqueezeViT, grounding losses, an Optuna search, evaluation (metrics, statistics, XAI metrics, latency) and figure scripts.
3. You run training on a GPU machine, since this container has none. Each run writes JSON logs, which I turn into tables and figures.
4. In parallel, you begin collecting field images and arrange pathologist labelling.

## 13. Ethics notes

All results will come from runs you executed. Logs, seeds and splits are archived. Figures are generated by script, without manual image editing. AI assistance in drafting will be disclosed per the target journal's policy (most Elsevier/Springer journals require a statement, and AI tools cannot be authors). Every reference must be read by the authors before citation.
