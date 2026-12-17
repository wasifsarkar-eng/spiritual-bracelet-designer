(function () {
	const { createElement: el, Fragment, render, useEffect, useMemo, useRef, useState } = wp.element;

	if (!window.SBD_DATA) {
		return;
	}

	const FALLBACK_ENERGY_COLOR = "#BFD4DC";
	// Energies are defined in PHP (get_energy_options / get_energy_colors) and
	// localized in; the list here is only a safety net for a stale SBD_DATA.
	const ENERGIES = Array.isArray(window.SBD_DATA.energies) && window.SBD_DATA.energies.length
		? window.SBD_DATA.energies
		: [
			{ id: "protection", label: "Protection", color: "#F48C9E" },
			{ id: "love", label: "Love", color: "#FF8FB1" },
			{ id: "clarity", label: "Clarity", color: "#F0C419" },
			{ id: "wisdom", label: "Wisdom", color: "#BE97F2" },
		];
	const ENERGY_MAP = ENERGIES.reduce((accumulator, energy) => {
		accumulator[energy.id] = energy;
		return accumulator;
	}, {});
	const energyLabel = (energy) => (ENERGY_MAP[energy] ? ENERGY_MAP[energy].label : energy);

	const MENU_CRYSTALS = "crystals";
	const MENU_ZODIAC = "zodiac";

	const findSize = (sizes, id) => sizes.find((size) => size.id === id) || sizes[0];
	const cloneBeads = (beads) => beads.map((bead) => ({ ...bead }));
	const normalizeBeads = (beads) => beads.slice().map((bead, index) => ({ ...bead, position: index }));
	const formatCurrency = (amount) => `${window.SBD_DATA.currencySymbol}${Number(amount || 0).toFixed(2)}`;
	const radialGradient = (color) => `radial-gradient(circle at 30% 30%, rgba(255,255,255,0.95), ${color} 52%, rgba(15,38,54,0.2) 100%)`;
	const beadMaskId = (beadId) => `sbd-bead-mask-${String(beadId).replace(/[^a-zA-Z0-9_-]/g, "")}`;
	const svgImageProps = (imageUrl) => ({
		href: imageUrl,
		xlinkHref: imageUrl,
	});

	const createBeadFromPalette = (paletteItem, position) => ({
		id: `bead-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
		paletteId: paletteItem.id,
		color: paletteItem.color,
		name: paletteItem.name,
		description: paletteItem.description || "",
		image: paletteItem.image || "",
		starSigns: Array.isArray(paletteItem.starSigns) ? paletteItem.starSigns : [],
		energy: paletteItem.energy,
		price: paletteItem.price,
		position,
		premium: !!paletteItem.premium,
	});

	const calcAnalysis = (beads) => {
		const counts = {};

		beads.forEach((bead) => {
			if (!bead.energy) {
				return;
			}

			counts[bead.energy] = (counts[bead.energy] || 0) + 1;
		});

		const total = beads.length || 1;

		// Only the energies actually on the bracelet, strongest first.
		return ENERGIES
			.filter((energy) => counts[energy.id])
			.map((energy) => ({
				key: energy.id,
				label: energy.label,
				color: energy.color || FALLBACK_ENERGY_COLOR,
				count: counts[energy.id],
				percent: Math.round((counts[energy.id] / total) * 100),
			}))
			.sort((a, b) => b.count - a.count);
	};

	const GIFT_BOX_PRICE = Number(window.SBD_DATA.giftBoxPrice || 5);

	const SPACER_SETTINGS = window.SBD_DATA.spacers || {};
	const SPACER_FINISHES = Array.isArray(SPACER_SETTINGS.finishes) ? SPACER_SETTINGS.finishes : [];

	// One spacer per crystal. Either free, charged once per bracelet ("flat"),
	// or charged per spacer.
	const calcSpacerTotal = (beadCount, finishId) => {
		if (!beadCount || SPACER_SETTINGS.mode === "free") {
			return 0;
		}

		const finish = SPACER_FINISHES.find((item) => item.id === finishId);
		const unit = Number(finish ? finish.price : 0) || 0;

		return SPACER_SETTINGS.mode === "per_spacer" ? unit * beadCount : unit;
	};

	const calcTotals = (beads, finishId, withGiftBox) => {
		const base = Number(window.SBD_DATA.product.basePrice || 0);
		const beadsTotal = beads.reduce((sum, bead) => sum + Number(bead.price || 0), 0);
		const spacersTotal = calcSpacerTotal(beads.length, finishId);
		const giftBoxTotal = withGiftBox ? GIFT_BOX_PRICE : 0;
		return { base, beads: beadsTotal, spacers: spacersTotal, giftBox: giftBoxTotal, total: base + beadsTotal + spacersTotal + giftBoxTotal };
	};

		const getBeadMessage = (bead) => {
			if (!bead) {
				return window.SBD_DATA.i18n.hoverHint;
			}

		const description = bead.description ? ` ${bead.description}` : "";
		return `${bead.name} channels ${bead.energy}.${description}`;
	};

	const blobToDataUrl = (blob) => new Promise((resolve, reject) => {
		const reader = new FileReader();
		reader.onloadend = () => resolve(reader.result);
		reader.onerror = () => reject(new Error("Unable to read image data."));
		reader.readAsDataURL(blob);
	});

	const inlineSvgImages = async (svgNode) => {
		const clonedSvg = svgNode.cloneNode(true);
		const imageNodes = Array.from(clonedSvg.querySelectorAll("image"));

		await Promise.all(imageNodes.map(async (imageNode) => {
			const href = imageNode.getAttribute("href") || imageNode.getAttribute("xlink:href");
			if (!href || href.startsWith("data:")) {
				return;
			}

			try {
				const response = await fetch(href, { credentials: "same-origin" });
				if (!response.ok) {
					throw new Error("Image request failed.");
				}

				const blob = await response.blob();
				const dataUrl = await blobToDataUrl(blob);
				imageNode.setAttribute("href", dataUrl);
				imageNode.setAttributeNS("http://www.w3.org/1999/xlink", "href", dataUrl);
			} catch (error) {
				imageNode.setAttribute("crossorigin", "anonymous");
			}
		}));

		return clonedSvg;
	};

	const renderSvgToPng = async (svgNode) => {
		if (!svgNode) {
			throw new Error("Missing SVG node.");
		}

		const preparedSvgNode = await inlineSvgImages(svgNode);

		return new Promise((resolve, reject) => {
			const serializer = new XMLSerializer();
			const source = serializer.serializeToString(preparedSvgNode);
			const blob = new Blob([source], { type: "image/svg+xml;charset=utf-8" });
			const url = URL.createObjectURL(blob);
			const image = new Image();
			const viewBox = svgNode.viewBox.baseVal;
			const width = viewBox && viewBox.width ? viewBox.width : 800;
			const height = viewBox && viewBox.height ? viewBox.height : 800;

			image.onload = function () {
				const canvas = document.createElement("canvas");
				canvas.width = width * 2;
				canvas.height = height * 2;
				const context = canvas.getContext("2d");
				context.fillStyle = "#d7eff1";
				context.fillRect(0, 0, canvas.width, canvas.height);
				context.drawImage(image, 0, 0, canvas.width, canvas.height);
				URL.revokeObjectURL(url);
				resolve(canvas.toDataURL("image/png"));
			};

			image.onerror = function () {
				URL.revokeObjectURL(url);
				reject(new Error("Unable to render PNG preview."));
			};

			image.src = url;
		});
	};

	const exportSvgAsPng = async (svgNode) => {
		const dataUrl = await renderSvgToPng(svgNode);
		const link = document.createElement("a");
		link.download = "spiritual-bracelet-design.png";
		link.href = dataUrl;
		link.click();
	};

	function BraceletDesigner({ mountNode }) {
		const productId = Number(mountNode.dataset.productId);
		const sizes = window.SBD_DATA.sizes || [];
		const palette = window.SBD_DATA.palette || [];
		const starSigns = window.SBD_DATA.starSigns || [];
		const customer = window.SBD_DATA.customer || {};
		const isLoggedIn = !!customer.isLoggedIn;
		const [selectedSize, setSelectedSize] = useState(window.SBD_DATA.defaults.initialSize || "6_0");
		const [selectedMenu, setSelectedMenu] = useState(window.SBD_DATA.defaults.initialMenu || MENU_CRYSTALS);
		const [selectedStarSign, setSelectedStarSign] = useState("all");
		// Required choice: nothing is preselected, the customer must pick one.
		const [spacerFinish, setSpacerFinish] = useState("");
		const [spacerError, setSpacerError] = useState(false);
		const [giftBox, setGiftBox] = useState(false);
		const [isGiftBoxModalOpen, setIsGiftBoxModalOpen] = useState(false);
		const [beads, setBeads] = useState([]);
		const [history, setHistory] = useState({ past: [], future: [] });
		const [hoveredBeadId, setHoveredBeadId] = useState(null);
		const [selectedSwapIndex, setSelectedSwapIndex] = useState(null);
		const [dragIndex, setDragIndex] = useState(null);
		const [dragOverSlot, setDragOverSlot] = useState(null);
		const [dragPointer, setDragPointer] = useState(null);
		const [notice, setNotice] = useState(window.SBD_DATA.i18n.hoverHint);
		const [paletteTooltip, setPaletteTooltip] = useState(null);
		const [requestComment, setRequestComment] = useState("");
		const [requestName, setRequestName] = useState(customer.name || "");
		const [requestEmail, setRequestEmail] = useState(customer.email || "");
		const [requestPhone, setRequestPhone] = useState(customer.phone || "");
		const [requestStatus, setRequestStatus] = useState("");
		const [isSendingRequest, setIsSendingRequest] = useState(false);
		const [paletteCanScrollUp, setPaletteCanScrollUp] = useState(false);
		const [paletteCanScrollDown, setPaletteCanScrollDown] = useState(false);
		const svgRef = useRef(null);
		const paletteShellRef = useRef(null);
		const paletteScrollRef = useRef(null);
		const dragIndexRef = useRef(null);
		const dragOverSlotRef = useRef(null);
		const dragFrameRef = useRef(null);

		const isZodiacMenu = selectedMenu === MENU_ZODIAC;
		const activeSize = useMemo(() => findSize(sizes, selectedSize), [selectedSize, sizes]);
		const crystalSlotCount = Number(activeSize.slots || 0);
		const totalSlotCount = Number(activeSize.total_slots || crystalSlotCount + 1);
		const spacerIndex = 0;
		const totals = useMemo(() => calcTotals(beads, spacerFinish, giftBox), [beads, spacerFinish, giftBox]);
		const analysis = useMemo(() => calcAnalysis(beads), [beads]);
		const filteredPalette = useMemo(() => {
			const byMenu = palette.filter((item) => {
				const menuTypes = Array.isArray(item.menuTypes) && item.menuTypes.length ? item.menuTypes : [item.menuType || MENU_CRYSTALS];
				return menuTypes.includes(selectedMenu);
			});
			if (!isZodiacMenu || selectedStarSign === "all") {
				return byMenu;
			}

			return byMenu.filter((item) => Array.isArray(item.starSigns) && item.starSigns.some((sign) => sign.id === selectedStarSign));
		}, [palette, selectedMenu, selectedStarSign, isZodiacMenu]);
		const hoveredBead = beads.find((bead) => bead.id === hoveredBeadId) || null;
		const selectedSwapBead = selectedSwapIndex != null ? beads[selectedSwapIndex] || null : null;
		const grabbedBead = dragIndex != null ? beads[dragIndex] || null : null;
		const selectedSpacer = SPACER_FINISHES.find((finish) => finish.id === spacerFinish) || null;
		const dragTargetIndex = dragOverSlot != null ? dragOverSlot : dragIndex;
		const setDragPointerPosition = (x, y) => {
			if (dragFrameRef.current) {
				cancelAnimationFrame(dragFrameRef.current);
			}

			dragFrameRef.current = window.requestAnimationFrame(() => {
				setDragPointer({ x, y });
				dragFrameRef.current = null;
			});
		};

		const updateDragPointer = (event) => {
			if (!event || typeof event.clientX !== "number" || typeof event.clientY !== "number") {
				return;
			}

			setDragPointerPosition(event.clientX, event.clientY);
		};

		const isValidEmail = (value) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value || "").trim());

		const clearDragCursor = () => {
			document.documentElement.style.removeProperty("--sbd-drag-cursor");
			if (document.body) {
				document.body.classList.remove("sbd-drag-cursor-active");
			}
		};

		const setDragCursor = (bead) => {
			if (!bead) {
				clearDragCursor();
				return;
			}

			const beadMarkup = bead.image
				? `<image href="${String(bead.image).replace(/"/g, "&quot;")}" xlink:href="${String(bead.image).replace(/"/g, "&quot;")}" x="7" y="7" width="30" height="30" preserveAspectRatio="xMidYMid slice" clip-path="url(#sbdCursorClip)" />`
				: `<circle cx="22" cy="22" r="15" fill="${String(bead.color || "#ffffff").replace(/"/g, "")}" />`;
			const svgCursor = `
				<svg xmlns="http://www.w3.org/2000/svg" width="44" height="44" viewBox="0 0 44 44">
					<defs>
						<clipPath id="sbdCursorClip">
							<circle cx="22" cy="22" r="15" />
						</clipPath>
						<radialGradient id="sbdCursorHighlight" cx="30%" cy="30%" r="70%">
							<stop offset="0%" stop-color="rgba(255,255,255,0.98)" />
							<stop offset="42%" stop-color="rgba(255,255,255,0.38)" />
							<stop offset="100%" stop-color="rgba(255,255,255,0)" />
						</radialGradient>
					</defs>
					<circle cx="22" cy="22" r="18" fill="rgba(255,255,255,0.14)" stroke="rgba(255,255,255,0.92)" stroke-width="2" />
					${beadMarkup}
					<circle cx="16" cy="15" r="7" fill="url(#sbdCursorHighlight)" />
				</svg>
			`.trim();
			const cursorValue = `url("data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svgCursor)}") 22 22, grabbing`;
			document.documentElement.style.setProperty("--sbd-drag-cursor", cursorValue);
			if (document.body) {
				document.body.classList.add("sbd-drag-cursor-active");
			}
		};

		const getBeadTooltip = (bead) => (bead && bead.description ? bead.description : bead ? bead.name : "");
		const showPaletteTooltip = (bead, targetNode) => {
			if (!bead || !targetNode || !paletteShellRef.current) {
				return;
			}

			const text = getBeadTooltip(bead);
			if (!text) {
				setPaletteTooltip(null);
				return;
			}

			const itemRect = targetNode.getBoundingClientRect();
			const shellRect = paletteShellRef.current.getBoundingClientRect();
			const maxTooltipWidth = 420;
			const horizontalPadding = 16;
			const itemCenter = itemRect.left - shellRect.left + (itemRect.width / 2);
			const minLeft = horizontalPadding + (maxTooltipWidth / 2);
			const maxLeft = shellRect.width - horizontalPadding - (maxTooltipWidth / 2);
			const clampedLeft = shellRect.width <= (maxTooltipWidth + (horizontalPadding * 2))
				? shellRect.width / 2
				: Math.min(Math.max(itemCenter, minLeft), maxLeft);
			setPaletteTooltip({
				text,
				left: clampedLeft,
				top: itemRect.top - shellRect.top - 12,
			});
		};
		const hidePaletteTooltip = () => {
			setPaletteTooltip(null);
		};

		useEffect(() => {
			if (grabbedBead) {
				setNotice(`Holding ${grabbedBead.name}. Drop it on another bead to switch positions.`);
			} else if (selectedSwapBead) {
				setNotice(`Selected ${selectedSwapBead.name}. Choose another bead to swap positions.`);
			} else if (hoveredBead) {
				setNotice(getBeadMessage(hoveredBead));
			} else if (!beads.length) {
				setNotice(window.SBD_DATA.i18n.emptyCanvas);
			} else {
				setNotice(window.SBD_DATA.i18n.hoverHint);
			}
		}, [grabbedBead, selectedSwapBead, hoveredBead, beads.length]);

		useEffect(() => {
			dragIndexRef.current = dragIndex;
		}, [dragIndex]);

		useEffect(() => {
			dragOverSlotRef.current = dragOverSlot;
		}, [dragOverSlot]);

		useEffect(() => {
			if (dragIndex == null) {
				setDragPointer(null);
				return undefined;
			}

			const handlePointerMove = (event) => {
				updateDragState(event);
			};

			const handlePointerRelease = (event) => {
				const targetIndex = findNearestSlotIndex(event);
				if (targetIndex != null) {
					completeDrop(targetIndex, event);
				} else {
					endDrag();
				}
			};

			window.addEventListener("pointermove", handlePointerMove);
			window.addEventListener("pointerup", handlePointerRelease);
			window.addEventListener("pointercancel", handlePointerRelease);

			return () => {
				window.removeEventListener("pointermove", handlePointerMove);
				window.removeEventListener("pointerup", handlePointerRelease);
				window.removeEventListener("pointercancel", handlePointerRelease);
			};
		}, [dragIndex]);

		useEffect(() => () => {
			if (dragFrameRef.current) {
				cancelAnimationFrame(dragFrameRef.current);
			}
			clearDragCursor();
		}, []);

		const updatePaletteScrollState = () => {
			const node = paletteScrollRef.current;
			if (!node) {
				setPaletteCanScrollUp(false);
				setPaletteCanScrollDown(false);
				return;
			}

			const maxScrollTop = Math.max(0, node.scrollHeight - node.clientHeight);
			setPaletteCanScrollUp(node.scrollTop > 4);
			setPaletteCanScrollDown(node.scrollTop < maxScrollTop - 4);
		};

		useEffect(() => {
			updatePaletteScrollState();
			hidePaletteTooltip();
		}, [selectedMenu, selectedStarSign, filteredPalette.length]);

		const scrollPaletteBy = (delta) => {
			const node = paletteScrollRef.current;
			if (!node) {
				return;
			}

			node.scrollBy({
				top: delta,
				behavior: "smooth",
			});
			hidePaletteTooltip();
		};

		const commitBeadState = (updater) => {
			setBeads((current) => {
				const next = normalizeBeads(updater(cloneBeads(current)));
				setHistory((previous) => ({
					past: [...previous.past, current],
					future: [],
				}));
				return next;
			});
		};

		const addBead = (paletteItem) => {
			if (beads.length >= crystalSlotCount) {
				setNotice(`This ${activeSize.label.toLowerCase()} is full. Remove a bead or choose a larger fit.`);
				return;
			}

			commitBeadState((current) => [...current, createBeadFromPalette(paletteItem, current.length)]);
			setNotice(getBeadMessage(paletteItem));
		};

		const removeBead = (beadId) => {
			setSelectedSwapIndex(null);
			commitBeadState((current) => current.filter((bead) => bead.id !== beadId));
		};

		const resetCanvas = () => {
			setHistory((previous) => ({
				past: [...previous.past, beads],
				future: [],
			}));
			setSelectedSwapIndex(null);
			setBeads([]);
		};

		const handleMenuChange = (nextMenu) => {
			if (nextMenu === selectedMenu) {
				return;
			}

			setSelectedMenu(nextMenu);
			setSelectedStarSign("all");
			resetCanvas();
			setNotice(window.SBD_DATA.i18n.menuChangedNotice);
		};

		const applySize = (sizeId) => {
			const nextSize = findSize(sizes, sizeId);
			setSelectedSize(nextSize.id);
			setSelectedSwapIndex(null);
			setBeads((current) => {
				const trimmed = normalizeBeads(current.slice(0, Number(nextSize.slots || 0)));
				setHistory((previous) => ({
					past: [...previous.past, current],
					future: [],
				}));
				return trimmed;
			});
		};

		const undo = () => {
			if (!history.past.length) {
				return;
			}

			const previous = history.past[history.past.length - 1];
			setHistory({
				past: history.past.slice(0, -1),
				future: [beads, ...history.future],
			});
			setSelectedSwapIndex(null);
			setBeads(previous);
		};

		const redo = () => {
			if (!history.future.length) {
				return;
			}

			const next = history.future[0];
			setHistory({
				past: [...history.past, beads],
				future: history.future.slice(1),
			});
			setSelectedSwapIndex(null);
			setBeads(next);
		};

		const moveBead = (fromIndex, toIndex) => {
			if (fromIndex === toIndex || fromIndex == null || toIndex == null) {
				return;
			}

			commitBeadState((current) => {
				if (fromIndex < 0 || toIndex < 0 || fromIndex >= current.length || toIndex >= current.length) {
					return current;
				}

				const reordered = current.slice();
				const moved = reordered[fromIndex];
				reordered[fromIndex] = reordered[toIndex];
				reordered[toIndex] = moved;
				return reordered;
			});
		};

		const handleBeadSelection = (index) => {
			if (index == null) {
				return;
			}

			if (selectedSwapIndex == null) {
				setSelectedSwapIndex(index);
				return;
			}

			if (selectedSwapIndex === index) {
				setSelectedSwapIndex(null);
				return;
			}

			moveBead(selectedSwapIndex, index);
			setSelectedSwapIndex(null);
		};

		const beginDrag = (index, event) => {
			if (event) {
				event.preventDefault();
				event.stopPropagation();
				if (event.currentTarget && typeof event.currentTarget.setPointerCapture === "function" && event.pointerId != null) {
					event.currentTarget.setPointerCapture(event.pointerId);
				}
			}
			dragIndexRef.current = index;
			dragOverSlotRef.current = index;
			setDragIndex(index);
			setDragOverSlot(index);
			updateDragPointer(event);
			setDragCursor(beads[index] || null);
		};

		const allowDrop = (targetIndex, event) => {
			if (dragIndexRef.current == null) {
				return;
			}
			if (event) {
				event.preventDefault();
				event.stopPropagation();
			}
			dragOverSlotRef.current = targetIndex;
			setDragOverSlot(targetIndex);
		};

		const completeDrop = (targetIndex, event) => {
			if (event) {
				event.preventDefault();
				event.stopPropagation();
			}
			const fromIndex = dragIndexRef.current;
			dragIndexRef.current = null;
			dragOverSlotRef.current = null;
			setDragIndex(null);
			setDragOverSlot(null);
			setDragPointer(null);
			clearDragCursor();
			moveBead(fromIndex, targetIndex);
		};

		const endDrag = () => {
			dragIndexRef.current = null;
			dragOverSlotRef.current = null;
			setDragIndex(null);
			setDragOverSlot(null);
			setDragPointer(null);
			clearDragCursor();
		};

		const finalizeDesign = async (selectedGiftBox = giftBox) => {
			if (!beads.length) {
				setNotice("Add at least one crystal before finalizing.");
				return;
			}

			// A spacer finish is required before the design can be added to the cart.
			if (SPACER_FINISHES.length && !spacerFinish) {
				setSpacerError(true);
				setNotice(window.SBD_DATA.i18n.spacerRequired);
				return;
			}


			const payload = {
				productId,
				size: activeSize.id,
				spacerFinish,
				giftBox: selectedGiftBox,
				beads: beads.map((bead, index) => ({
					...bead,
					position: index,
				})),
			};

			try {
				const response = await fetch(window.SBD_DATA.restUrl, {
					method: "POST",
					headers: {
						"Content-Type": "application/json",
						"X-WP-Nonce": window.SBD_DATA.restNonce,
					},
					body: JSON.stringify(payload),
				});

				if (!response.ok) {
					throw new Error("Validation failed.");
				}
			} catch (error) {
				setNotice("We couldn't validate the design right now. Please try again.");
				return;
			}

			let previewImage = "";

			try {
				previewImage = await renderSvgToPng(svgRef.current);
			} catch (error) {
				setNotice("The design was saved without a preview image. You can still continue.");
			}

			const form = document.createElement("form");
			form.method = "post";
			form.action = window.SBD_DATA.product.cartUrl || window.SBD_DATA.product.addToCartUrl;
			form.className = "sbd-hidden-form";

			const fields = {
				"add-to-cart": productId,
				product_id: productId,
				quantity: 1,
				sbd_product_id: productId,
				sbd_nonce: window.SBD_DATA.finalizeNonce,
				sbd_configuration_image: previewImage,
				sbd_configuration: JSON.stringify({
					size: activeSize.id,
					spacerFinish,
					giftBox: selectedGiftBox,
					beads: beads.map((bead, index) => ({
						id: bead.id,
						paletteId: bead.paletteId,
						position: index,
					})),
					saved: new Date().toISOString(),
				}),
			};

			Object.entries(fields).forEach(([name, value]) => {
				const input = document.createElement("input");
				input.type = "hidden";
				input.name = name;
				input.value = value;
				form.appendChild(input);
			});

			document.body.appendChild(form);
			form.submit();
		};

		const submitStoneRequest = async () => {
			const trimmedComment = requestComment.trim();
			const trimmedName = requestName.trim();
			const trimmedEmail = requestEmail.trim();
			const trimmedPhone = requestPhone.trim();

			if (!trimmedComment) {
				setRequestStatus(window.SBD_DATA.i18n.requestRequiredComment);
				return;
			}

			if (!trimmedName) {
				setRequestStatus(window.SBD_DATA.i18n.requestRequiredName);
				return;
			}

			if (!trimmedEmail || !isValidEmail(trimmedEmail)) {
				setRequestStatus(window.SBD_DATA.i18n.requestRequiredEmail);
				return;
			}

			if (!isLoggedIn && !trimmedPhone) {
				setRequestStatus(window.SBD_DATA.i18n.requestRequiredPhone);
				return;
			}

			setIsSendingRequest(true);
			setRequestStatus("");

			try {
				const response = await fetch(window.SBD_DATA.requestUrl, {
					method: "POST",
					headers: {
						"Content-Type": "application/json",
						"X-WP-Nonce": window.SBD_DATA.restNonce,
					},
					body: JSON.stringify({
						productId,
						size: activeSize.label,
						beads: beads.map((bead) => ({ name: bead.name, energy: bead.energy })),
						comment: trimmedComment,
						name: trimmedName,
						email: trimmedEmail,
						phone: trimmedPhone,
					}),
				});

				const data = await response.json().catch(() => ({}));

				if (!response.ok) {
					throw new Error(data.message || window.SBD_DATA.i18n.requestError);
				}

				setRequestStatus(data.message || "Request sent.");
				setRequestComment("");
				setRequestName(isLoggedIn ? (customer.name || "") : "");
				setRequestEmail(isLoggedIn ? (customer.email || "") : "");
				setRequestPhone(isLoggedIn ? (customer.phone || "") : "");
			} catch (error) {
				setRequestStatus(error.message || window.SBD_DATA.i18n.requestError);
			} finally {
				setIsSendingRequest(false);
			}
		};

		const renderRequestSection = () => el("div", { className: "sbd-request-section" },
			el("div", { className: "sbd-request-note" }, window.SBD_DATA.i18n.requestStoneNote),
			el("div", { className: "sbd-request-form" },
				el("div", { className: "sbd-request-title" }, window.SBD_DATA.i18n.requestStoneTitle),
				el("div", { className: "sbd-request-grid" },
					el("label", { className: "sbd-request-field" },
						el("span", { className: "sbd-request-label" }, window.SBD_DATA.i18n.requestNameLabel),
						el("input", {
							type: "text",
							className: "sbd-request-input",
							value: requestName,
							onChange: (event) => setRequestName(event.target.value),
							placeholder: window.SBD_DATA.i18n.requestNamePlaceholder,
						})
					),
					el("label", { className: "sbd-request-field" },
						el("span", { className: "sbd-request-label" }, window.SBD_DATA.i18n.requestEmailLabel),
						el("input", {
							type: "email",
							className: "sbd-request-input",
							value: requestEmail,
							onChange: (event) => setRequestEmail(event.target.value),
							placeholder: window.SBD_DATA.i18n.requestEmailPlaceholder,
						})
					)
				),
				el("label", { className: "sbd-request-field" },
					el("span", { className: "sbd-request-label" }, window.SBD_DATA.i18n.requestPhoneLabel),
					el("input", {
						type: "tel",
						className: "sbd-request-input",
						value: requestPhone,
						onChange: (event) => setRequestPhone(event.target.value),
						placeholder: window.SBD_DATA.i18n.requestPhonePlaceholder,
					})
				),
				el("label", { className: "sbd-request-field" },
					el("span", { className: "sbd-request-label" }, window.SBD_DATA.i18n.requestCommentLabel),
					el("textarea", {
						className: "sbd-request-textarea",
						value: requestComment,
						onChange: (event) => setRequestComment(event.target.value),
						placeholder: window.SBD_DATA.i18n.requestPlaceholder,
						rows: 4,
					})
				),
				el("button", {
					type: "button",
					className: "sbd-request-button",
					onClick: submitStoneRequest,
					disabled: isSendingRequest,
				}, isSendingRequest ? window.SBD_DATA.i18n.requestSending : window.SBD_DATA.i18n.requestSend),
				requestStatus
					? el("div", { className: "sbd-request-status", "aria-live": "polite" }, requestStatus)
					: null
			)
		);

		const center = 260;
		// A wider ring maintains a visible gap around the enlarged beads and spacer.
		const radius = totalSlotCount > 22 ? 210 : 184;
		const slotRadius = totalSlotCount > 22 ? 22 : 26;
		const spacerRadius = slotRadius + 3;
		const slots = Array.from({ length: totalSlotCount }, (_, index) => {
			const angle = ((Math.PI * 2) / totalSlotCount) * index - Math.PI / 2;
			return {
				index,
				x: center + Math.cos(angle) * radius,
				y: center + Math.sin(angle) * radius,
				isSpacer: index === spacerIndex,
				beadIndex: index < spacerIndex ? index : index - 1,
			};
		});
		const hoveredSlot = hoveredBead
			? slots.find((slot) => !slot.isSpacer && beads[slot.beadIndex] && beads[slot.beadIndex].id === hoveredBead.id) || null
			: null;
		const hoveredTooltip = hoveredBead ? getBeadTooltip(hoveredBead) || getBeadMessage(hoveredBead) : "";

		const findNearestSlotIndex = (event) => {
			if (dragIndexRef.current == null || !svgRef.current) {
				return null;
			}

			const svgRect = svgRef.current.getBoundingClientRect();
			if (!svgRect.width || !svgRect.height) {
				return null;
			}

			if (
				event.clientX < svgRect.left ||
				event.clientX > svgRect.right ||
				event.clientY < svgRect.top ||
				event.clientY > svgRect.bottom
			) {
				return null;
			}

			const viewBox = svgRef.current.viewBox.baseVal;
			const scaleX = viewBox && viewBox.width ? viewBox.width / svgRect.width : 1;
			const scaleY = viewBox && viewBox.height ? viewBox.height / svgRect.height : 1;
			const pointX = (event.clientX - svgRect.left) * scaleX;
			const pointY = (event.clientY - svgRect.top) * scaleY;

			let nearestSlot = null;
			let nearestDistance = Number.POSITIVE_INFINITY;

			slots.forEach((slot) => {
				if (slot.isSpacer) {
					return;
				}

				const distance = Math.hypot(slot.x - pointX, slot.y - pointY);
				if (distance < nearestDistance) {
					nearestDistance = distance;
					nearestSlot = slot.beadIndex;
				}
			});

			return nearestSlot;
		};

		const updateDragState = (event) => {
			updateDragPointer(event);
			const targetIndex = findNearestSlotIndex(event);
			dragOverSlotRef.current = targetIndex;
			setDragOverSlot(targetIndex);
		};

		const handleCanvasPointerMove = (event) => {
			if (dragIndexRef.current == null) {
				return;
			}
			updateDragState(event);
		};

		return el(
			Fragment,
			null,
			isGiftBoxModalOpen
				? el("div", { className: "sbd-gift-box-modal", role: "dialog", "aria-modal": "true", "aria-label": "Gift box option" },
					el("div", { className: "sbd-gift-box-modal-card" },
						el("h3", { className: "sbd-gift-box-modal-title" }, "Add a Gift Box?"),
						el("p", { className: "sbd-gift-box-modal-copy" }, `Add a gift box to your bracelet for ${formatCurrency(GIFT_BOX_PRICE)}.`),
						el("label", { className: "sbd-gift-box-option" },
							el("input", { type: "checkbox", checked: giftBox, onChange: (event) => setGiftBox(event.currentTarget.checked) }),
							el("span", null, `Yes, add the gift box for ${formatCurrency(GIFT_BOX_PRICE)}`)
						),
						el("div", { className: "sbd-gift-box-modal-actions" },
							el("button", { type: "button", className: "sbd-ghost-button", onClick: () => setIsGiftBoxModalOpen(false) }, "Cancel"),
							el("button", { type: "button", className: "sbd-finalize-button", onClick: () => { setIsGiftBoxModalOpen(false); finalizeDesign(giftBox); } }, "Continue to Cart")
						)
					)
				)
				: null,			grabbedBead && dragPointer
				? el("div", {
					className: "sbd-drag-avatar",
					"aria-hidden": "true",
					style: {
						left: `${dragPointer.x + 18}px`,
						top: `${dragPointer.y - 18}px`,
						width: "42px",
						height: "42px",
					},
				},
					el("div", { className: "sbd-drag-avatar-bead" },
						grabbedBead.image
							? el("img", { className: "sbd-drag-avatar-image", src: grabbedBead.image, alt: "" })
							: el("span", { className: "sbd-drag-avatar-swatch", style: { background: radialGradient(grabbedBead.color) } }),
						el("span", { className: "sbd-drag-avatar-shine" })
					)
				)
				: null,
			el("div", { className: "sbd-stage" },
				window.SBD_DATA.i18n.designerTitle
					? el("div", { className: "sbd-heading-wrap" }, el("h2", { className: "sbd-heading" }, window.SBD_DATA.i18n.designerTitle))
					: null,
				el("div", { className: "sbd-layout" },
					el("main", { className: "sbd-panel sbd-panel-center" },
						el("div", { className: "sbd-canvas-card" },
							el("div", { className: "sbd-canvas-note sbd-canvas-note-size" },
								el("div", { className: "sbd-empty-state" }, window.SBD_DATA.i18n.emptyCanvas),
								el("div", { className: "sbd-canvas-note-description" }, notice)
							),
							el("div", { className: "sbd-canvas-toolbar" },
								el("div", { className: "sbd-toolbar-group sbd-toolbar-history" },
									el("button", { type: "button", className: "sbd-ghost-button", onClick: undo, disabled: !history.past.length }, window.SBD_DATA.i18n.undo),
									el("button", { type: "button", className: "sbd-ghost-button", onClick: redo, disabled: !history.future.length }, window.SBD_DATA.i18n.redo)
								),
								SPACER_FINISHES.length
									? el("div", { className: `sbd-toolbar-group sbd-spacer-group${spacerError ? " has-error" : ""}` },
										el("span", { className: "sbd-spacer-label" },
											window.SBD_DATA.i18n.spacerLabel,
											el("span", { className: "sbd-spacer-required", "aria-hidden": "true" }, "*")
										),
										el("div", {
											className: `sbd-spacer-toggle${spacerError ? " is-invalid" : ""}`,
											role: "radiogroup",
											"aria-label": window.SBD_DATA.i18n.spacerLabel,
											"aria-required": "true",
											"aria-invalid": spacerError ? "true" : "false",
										},
											SPACER_FINISHES.map((finish) =>
												el("button", {
													key: finish.id,
													type: "button",
													className: `sbd-spacer-option${spacerFinish === finish.id ? " is-active" : ""}`,
													onClick: () => {
														setSpacerFinish(finish.id);
														setSpacerError(false);
													},
													role: "radio",
													"aria-checked": spacerFinish === finish.id ? "true" : "false",
												},
                                                    finish.image
                                                        ? el("img", { className: "sbd-spacer-swatch-image", src: finish.image, alt: "", "aria-hidden": "true" })
                                                        : el("span", { className: "sbd-spacer-swatch", "aria-hidden": "true", style: { background: radialGradient(finish.color) } }),
													el("span", { className: "sbd-spacer-option-text" },
														el("span", { className: "sbd-spacer-option-name" }, finish.label),
														el("span", { className: "sbd-spacer-option-price" }, finish.price > 0 ? `${formatCurrency(finish.price)} ea.` : "‘FREE’")
													),
													finish.tooltip
														? el("span", { className: "sbd-spacer-tooltip", role: "tooltip" }, finish.tooltip)
														: null
												)
											)
										)
									)
									: null,
								el("div", { className: "sbd-toolbar-group sbd-toolbar-actions" },
									el("button", { type: "button", className: "sbd-ghost-button", onClick: () => exportSvgAsPng(svgRef.current) }, window.SBD_DATA.i18n.export),
									el("button", { type: "button", className: "sbd-primary-soft-button", onClick: resetCanvas }, window.SBD_DATA.i18n.reset)
								)
							),
							grabbedBead
								? el("div", { className: "sbd-drag-status", "aria-live": "polite" },
									grabbedBead.image
										? el("img", { className: "sbd-drag-status-image", src: grabbedBead.image, alt: "" })
										: el("span", { className: "sbd-drag-status-swatch", style: { background: radialGradient(grabbedBead.color) }, "aria-hidden": "true" }),
									el("span", { className: "sbd-drag-status-copy" },
										el("span", { className: "sbd-drag-status-kicker" }, "Holding"),
										el("span", { className: "sbd-drag-status-name" }, grabbedBead.name)
									)
								)
								: null,
							el("div", { className: "sbd-svg-wrap" },
								el("svg", {
									ref: svgRef,
									className: "sbd-bracelet-svg",
									viewBox: "0 0 520 520",
									role: "img",
									"aria-label": "Bracelet designer canvas",
									onPointerMove: handleCanvasPointerMove,
									onPointerLeave: () => {
										if (dragIndexRef.current != null) {
											dragOverSlotRef.current = null;
											setDragOverSlot(null);
										}
									},
								},
									el("defs", null,
										el("radialGradient", { id: "canvasGlow" },
											el("stop", { offset: "0%", stopColor: "rgba(255,255,255,0.95)" }),
											el("stop", { offset: "75%", stopColor: "rgba(255,255,255,0.10)" }),
											el("stop", { offset: "100%", stopColor: "rgba(255,255,255,0)" })
										),
									),
									el("circle", { cx: center, cy: center, r: 195, fill: "url(#canvasGlow)" }),
									el("circle", { cx: center, cy: center, r: radius, fill: "none", stroke: "rgba(108,146,157,0.22)", strokeDasharray: "5 6" }),
									slots.map((slot) => {
										const bead = slot.isSpacer ? null : beads[slot.beadIndex] || null;
										const isHighlighted = bead && bead.id === hoveredBeadId;
										const isSelected = bead && selectedSwapIndex === slot.beadIndex;
										const isDragOverSlot = !slot.isSpacer && dragOverSlot === slot.beadIndex;
										return el("g", {
											key: `slot-${slot.index}`,
										},
											el("circle", {
												cx: slot.x,
												cy: slot.y,
												r: slot.isSpacer ? spacerRadius : slotRadius,
												fill: slot.isSpacer ? "rgba(255, 255, 255, 0.18)" : isDragOverSlot ? "rgba(255, 255, 255, 0.22)" : "rgba(255,255,255,0.12)",
												stroke: slot.isSpacer ? (selectedSpacer ? selectedSpacer.color : "rgba(255, 255, 255, 0.5)") : isDragOverSlot ? "rgba(255, 255, 255, 0.5)" : "rgba(255,255,255,0.18)",
												strokeWidth: slot.isSpacer ? 2.5 : isDragOverSlot ? 2 : 1,
												transition: "all 200ms ease",
											}),
                                            slot.isSpacer
                                                ? selectedSpacer && selectedSpacer.image
                                                    ? el("image", { href: selectedSpacer.image, x: slot.x - (spacerRadius - 2), y: slot.y - (spacerRadius - 2), width: (spacerRadius - 2) * 2, height: (spacerRadius - 2) * 2, preserveAspectRatio: "xMidYMid meet" })
                                                    : el("circle", { cx: slot.x, cy: slot.y, r: spacerRadius - 4, fill: selectedSpacer ? selectedSpacer.color : "rgba(255, 255, 255, 0.52)", opacity: 0.95 })
                                                : null,
                                            bead
												? el("g", {
													onPointerDown: (event) => beginDrag(slot.beadIndex, event),
													onClick: () => handleBeadSelection(slot.beadIndex),
													onMouseEnter: () => setHoveredBeadId(bead.id),
													onMouseLeave: () => setHoveredBeadId(null),
													onFocus: () => setHoveredBeadId(bead.id),
													onBlur: () => setHoveredBeadId(null),
													className: `sbd-bead-group${isHighlighted ? " is-highlighted" : ""}${isSelected ? " is-selected" : ""}${dragIndex === slot.beadIndex ? " is-dragging" : ""}`,
													tabIndex: 0,
													"aria-label": `${bead.name} bead`,
													style: { opacity: dragIndex === slot.beadIndex ? 0.6 : 1, cursor: dragIndex === slot.beadIndex ? "grabbing" : "grab" },
												},
													bead.image
														? el("defs", null,
															el("clipPath", { id: beadMaskId(bead.id) },
																el("circle", {
																	cx: slot.x,
																	cy: slot.y,
																	r: isHighlighted ? slotRadius + 3 : slotRadius,
																})
															)
														)
														: null,
													el("circle", {
														cx: slot.x,
														cy: slot.y,
														r: isHighlighted ? slotRadius + 3 : slotRadius,
														fill: bead.image ? "rgba(255,255,255,0.16)" : bead.color,
														filter: bead.premium ? "drop-shadow(0 12px 16px rgba(42,72,83,0.20))" : "drop-shadow(0 10px 14px rgba(42,72,83,0.14))",
														stroke: isSelected ? "#ffea00" : isHighlighted ? "#ffffff" : "rgba(255,255,255,0.16)",
														strokeWidth: isSelected ? 3 : isHighlighted ? 2.5 : 1,
													}),
													bead.image
														? el("image", {
															...svgImageProps(bead.image),
															x: slot.x - (isHighlighted ? slotRadius + 3 : slotRadius),
															y: slot.y - (isHighlighted ? slotRadius + 3 : slotRadius),
															width: (isHighlighted ? slotRadius + 3 : slotRadius) * 2,
															height: (isHighlighted ? slotRadius + 3 : slotRadius) * 2,
															preserveAspectRatio: "xMidYMid slice",
															clipPath: `url(#${beadMaskId(bead.id)})`,
														})
														: el("circle", {
															cx: slot.x - 8,
															cy: slot.y - 8,
															r: slotRadius / 2.5,
															fill: "rgba(255,255,255,0.46)",
														}),
													bead.image
														? el("circle", {
															cx: slot.x,
															cy: slot.y,
															r: slotRadius - 1.5,
															fill: "none",
															stroke: "rgba(255,255,255,0.35)",
															strokeWidth: 1.5,
														})
														: null,
													el("circle", {
														cx: slot.x + 5,
														cy: slot.y + 5,
														r: slotRadius - 3,
														fill: "none",
														stroke: isHighlighted ? "rgba(255,255,255,0.36)" : "rgba(255,255,255,0.16)",
													})
												)
												: null
										);
									}),
									el("circle", { cx: center, cy: center, r: 6, fill: "rgba(255,255,255,0.18)" })
								)
								,
								hoveredBead && hoveredSlot && hoveredTooltip
									? el("div", {
										className: "sbd-bead-tooltip",
										style: {
											"--sbd-tooltip-left": `${(hoveredSlot.x / 520) * 100}%`,
											"--sbd-tooltip-top": `${(hoveredSlot.y / 520) * 100}%`,
										},
									}, hoveredTooltip)
									: null
							),
							el("div", { className: "sbd-canvas-note-copy" }, window.SBD_DATA.i18n.beadSizeNote),
							// el("div", { className: "sbd-spacer-note" }, `Spacer slot included: ${activeSize.inches}" bracelet has ${crystalSlotCount} crystal slots + 1 hidden-knot spacer.`),
							beads.length
								? el("div", { className: "sbd-bead-list", role: "list", "aria-label": "Selected beads" },
									beads.map((bead, index) =>
										el("div", {
											key: bead.id,
										className: `sbd-bead-chip${hoveredBeadId === bead.id ? " is-hovered" : ""}${selectedSwapIndex === index ? " is-selected" : ""}${dragIndex === index ? " is-dragging" : ""}${dragTargetIndex === index ? " is-drop-target" : ""}`,
										role: "listitem",
										onPointerDown: (event) => beginDrag(index, event),
											onPointerEnter: (event) => allowDrop(index, event),
											onPointerUp: (event) => completeDrop(index, event),
											onClick: () => handleBeadSelection(index),
											onMouseEnter: () => setHoveredBeadId(bead.id),
											onMouseLeave: () => setHoveredBeadId(null),
										onFocus: () => setHoveredBeadId(bead.id),
										onBlur: () => setHoveredBeadId(null),
										tabIndex: 0,
									},
											bead.image
												? el("img", { className: "sbd-bead-chip-image", src: bead.image, alt: "" })
												: el("span", { className: "sbd-bead-chip-swatch", style: { background: radialGradient(bead.color) }, "aria-hidden": "true" }),
											el("span", { className: "sbd-bead-chip-copy" },
												el("span", { className: "sbd-bead-chip-text" }, `${index + 1}. ${bead.name}`)
											),
											el("button", {
												type: "button",
												className: "sbd-chip-remove",
												onPointerDown: (event) => {
													event.preventDefault();
													event.stopPropagation();
												},
												onPointerUp: (event) => {
													event.preventDefault();
													event.stopPropagation();
												},
												onClick: (event) => {
													event.preventDefault();
													event.stopPropagation();
													removeBead(bead.id);
												},
												"aria-label": `${window.SBD_DATA.i18n.remove}: ${bead.name}`,
											}, "x")
										)
									)
								)
								: el("div", { className: "sbd-empty-state" }, window.SBD_DATA.i18n.emptyCanvas)
						),
						renderRequestSection()
					),
					el("aside", { className: "sbd-panel sbd-panel-right" },
						el("section", { className: "sbd-card sbd-summary-card" },
							el("div", { className: "sbd-price-label" }, window.SBD_DATA.i18n.priceLabel),
							el("div", { className: "sbd-price-value" }, formatCurrency(totals.total)),
							el("div", { className: "sbd-price-breakdown" }, `Base ${formatCurrency(totals.base)} + Beads ${formatCurrency(totals.beads)}${spacerFinish ? ` + ${window.SBD_DATA.i18n.spacerLabel} ${totals.spacers ? formatCurrency(totals.spacers) : "Free"}` : ""}${totals.giftBox ? ` + Gift Box ${formatCurrency(totals.giftBox)}` : ""}`),
							el("div", { className: "sbd-checkout-note", "aria-live": "polite" }, window.SBD_DATA.i18n.checkoutDeliveryNote),
							el("button", { type: "button", className: "sbd-finalize-button", onClick: () => setIsGiftBoxModalOpen(true) }, window.SBD_DATA.i18n.addToCart)
						),
						el("section", { className: "sbd-card" },
							el("div", { className: "sbd-section-label" }, window.SBD_DATA.i18n.selectedSize),
							el("div", { className: "sbd-fitment-list", role: "radiogroup", "aria-label": "Wrist size selector" },
								sizes.map((size) =>
									el("button", {
										key: size.id,
										type: "button",
										className: `sbd-fitment-button${selectedSize === size.id ? " is-active" : ""}`,
										onClick: () => applySize(size.id),
										role: "radio",
										"aria-checked": selectedSize === size.id ? "true" : "false",
									}, `${size.inches}" - ${size.slots} stones`)
								)
							)
						),
						el("section", { className: "sbd-card" },
							el("div", { className: "sbd-section-label" }, window.SBD_DATA.i18n.analysisLabel),
							el("div", { className: "sbd-analysis-list" },
								analysis.length
									? analysis.map((item) =>
										el("div", { key: item.key, className: "sbd-analysis-row" },
											el("div", { className: "sbd-analysis-topline" },
												el("span", null, item.label),
												el("span", null, `${item.percent}%`)
											),
											el("div", { className: "sbd-progress-track", "aria-hidden": "true" },
												el("div", { className: "sbd-progress-fill", style: { width: `${item.percent}%`, background: item.color } })
											)
										)
									)
									: el("div", { className: "sbd-analysis-empty" }, window.SBD_DATA.i18n.analysisEmpty)
							)
						),
						el("section", { className: "sbd-card sbd-disclaimer-card" },
							el("div", { className: "sbd-disclaimer-text" }, window.SBD_DATA.i18n.crystalVariationDisclaimer)
						)
					),
					el("aside", { className: "sbd-panel sbd-panel-left" },
						el("section", { className: "sbd-card" },
							el("div", { className: "sbd-section-label" }, window.SBD_DATA.i18n.paletteLabel),
							el("div", { className: "sbd-menu-toggle-wrap" },
								el("div", { className: "sbd-menu-toggle-label" }, window.SBD_DATA.i18n.menuToggleLabel),
								el("div", {
									className: `sbd-menu-toggle${selectedMenu === MENU_ZODIAC ? " is-zodiac" : " is-crystals"}`,
									role: "radiogroup",
									"aria-label": window.SBD_DATA.i18n.menuToggleLabel,
								},
									el("button", {
										type: "button",
										className: `sbd-menu-toggle-button${selectedMenu === MENU_CRYSTALS ? " is-active" : ""}`,
										onClick: () => handleMenuChange(MENU_CRYSTALS),
										role: "radio",
										"aria-checked": selectedMenu === MENU_CRYSTALS ? "true" : "false",
									}, window.SBD_DATA.i18n.crystalsMenu),
									el("button", {
										type: "button",
										className: `sbd-menu-toggle-button${selectedMenu === MENU_ZODIAC ? " is-active" : ""}`,
										onClick: () => handleMenuChange(MENU_ZODIAC),
										role: "radio",
										"aria-checked": selectedMenu === MENU_ZODIAC ? "true" : "false",
									}, window.SBD_DATA.i18n.zodiacMenu)
								)
							),
							isZodiacMenu
								? el("div", { className: "sbd-star-sign-filter", role: "radiogroup", "aria-label": window.SBD_DATA.i18n.starSignLabel },
									starSigns.map((sign, index) =>
										el("button", {
											key: sign.id,
											type: "button",
											className: `sbd-star-sign-chip${selectedStarSign === sign.id ? " is-active" : ""}`,
											onClick: () => setSelectedStarSign(sign.id),
											role: "radio",
											"aria-checked": selectedStarSign === sign.id ? "true" : "false",
											style: { "--sbd-chip-index": index },
										}, sign.label)
									)
								)
								: null,
							el("div", {
								ref: paletteShellRef,
								className: `sbd-palette-scroll-shell${paletteCanScrollUp ? " has-up" : ""}${paletteCanScrollDown ? " has-down" : ""}`,
							},
								paletteTooltip
									? el("div", {
										className: "sbd-palette-item-tooltip",
										role: "status",
										"aria-live": "polite",
										style: {
											left: `${paletteTooltip.left}px`,
											top: `${paletteTooltip.top}px`,
										},
									}, paletteTooltip.text)
									: null,
								el("button", {
									type: "button",
									className: `sbd-palette-scroll-arrow is-up${paletteCanScrollUp ? " is-visible" : ""}`,
									onClick: () => scrollPaletteBy(-100),
									"aria-label": "Scroll up for more beads",
                                }, "\u2191"),
								el("div", {
									ref: paletteScrollRef,
									className: "sbd-palette-grid",
									onScroll: () => {
										updatePaletteScrollState();
										hidePaletteTooltip();
									},
								},
									filteredPalette.length
										? filteredPalette.map((item) =>
									el("button", {
										key: item.id,
										type: "button",
										className: "sbd-palette-item",
										onClick: () => addBead(item),
										onMouseEnter: (event) => {
											setNotice(getBeadMessage(item));
											showPaletteTooltip(item, event.currentTarget);
										},
										onMouseLeave: hidePaletteTooltip,
										onFocus: (event) => showPaletteTooltip(item, event.currentTarget),
										onBlur: hidePaletteTooltip,
									},
											item.image
												? el("span", { className: "sbd-palette-image-wrap", "aria-hidden": "true" },
													el("img", { className: "sbd-palette-image", src: item.image, alt: "" })
												)
												: el("span", { className: "sbd-palette-swatch", style: { background: radialGradient(item.color) }, "aria-hidden": "true" }),
											el("span", { className: "sbd-palette-name" }, item.name),
											el("span", { className: "sbd-palette-meta" }, `${energyLabel(item.energy)} - ${formatCurrency(item.price)}`)
										)
									)
										: el("div", { className: "sbd-filter-empty" }, isZodiacMenu && selectedStarSign !== "all" ? window.SBD_DATA.i18n.noStarMatches : window.SBD_DATA.i18n.noCrystalsForMenu)
								),
								el("button", {
									type: "button",
									className: `sbd-palette-scroll-arrow is-down${paletteCanScrollDown ? " is-visible" : ""}`,
									onClick: () => scrollPaletteBy(100),
									"aria-label": "Scroll down for more beads",
                                }, "\u2193")
							)
						)
					)
				)
			)
		);
	}

	function mountDesigner(node) {
		render(el(BraceletDesigner, { mountNode: node }), node);

		const shell = node.closest(".sbd-designer-shell") || node;
		const media = window.matchMedia("(max-width: 767px)");

		let rafId = 0;
		let lastPinned = null;

		const readTopOffsetPx = () => {
			const raw = getComputedStyle(shell).getPropertyValue("--sbd-mobile-sticky-offset").trim();
			const parsed = Number.parseFloat(raw);
			return Number.isFinite(parsed) ? parsed : 8;
		};

		const updatePinnedState = () => {
			rafId = 0;
			if (!media.matches) {
				if (lastPinned !== false) {
					shell.classList.remove("sbd-canvas-pinned");
					shell.style.removeProperty("--sbd-mobile-canvas-height");
					lastPinned = false;
				}
				return;
			}

			const stage = shell.querySelector(".sbd-stage");
			const centerPanel = shell.querySelector(".sbd-panel-center");
			if (!stage || !centerPanel) {
				return;
			}

			const offset = readTopOffsetPx();
			const stageRect = stage.getBoundingClientRect();
			const centerRect = centerPanel.getBoundingClientRect();
			const centerHeight = Math.max(0, Math.round(centerRect.height));

			// Pin after reaching the designer section, unpin once we've scrolled past it.
			const canPin = stageRect.top <= offset && (stageRect.bottom - centerHeight) > offset;

			if (lastPinned !== canPin) {
				shell.classList.toggle("sbd-canvas-pinned", canPin);
				lastPinned = canPin;
			}

			if (canPin) {
				shell.style.setProperty("--sbd-mobile-canvas-height", `${centerHeight}px`);
			} else {
				shell.style.setProperty("--sbd-mobile-canvas-height", "0px");
			}
		};

		const scheduleUpdate = () => {
			if (rafId) {
				return;
			}
			rafId = requestAnimationFrame(updatePinnedState);
		};

		// Ensure DOM has painted before first measurement.
		requestAnimationFrame(() => {
			updatePinnedState();
			requestAnimationFrame(updatePinnedState);
		});

		window.addEventListener("scroll", scheduleUpdate, { passive: true });
		window.addEventListener("resize", scheduleUpdate, { passive: true });
		window.addEventListener("orientationchange", scheduleUpdate, { passive: true });
		media.addEventListener?.("change", scheduleUpdate);
	}

	document.addEventListener("DOMContentLoaded", function () {
		document.querySelectorAll(".sbd-designer-shell").forEach(mountDesigner);
	});
})();
